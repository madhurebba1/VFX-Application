<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\LedgerAccount;
use App\Enums\PaymentStatus;
use App\Enums\TransferStatus;
use App\Exceptions\ConflictException;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SellerTransfer;
use App\Models\TransferReversal;
use App\Models\User;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RefundService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly LedgerService $ledger,
        private readonly PaymentStateService $states,
        private readonly DisputeService $disputes,
    ) {}

    public function simulate(Payment $payment, User $actor, int $amountPaise, string $idempotencyKey): Refund
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->managesProject($payment->assignment->project) && ! $actor->isFinanceAdmin()) {
            throw new ConflictException('You cannot request a refund for this payment.');
        }

        return DB::transaction(function () use ($payment, $actor, $amountPaise, $idempotencyKey) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $existing = Refund::query()
                ->where('payment_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            if (! in_array($locked->status, [PaymentStatus::Captured, PaymentStatus::PartiallyRefunded, PaymentStatus::Disputed], true)) {
                throw new ConflictException('This payment cannot be refunded.');
            }

            $remaining = $locked->amount_paise - $locked->refunded_paise;

            if ($amountPaise < 1 || $amountPaise > $remaining) {
                throw new ConflictException('The refund amount is not available.');
            }

            $withheld = $this->ledger->accountBalance($locked, LedgerAccount::DisputeClearing);

            if ($withheld > 0 && $amountPaise > $withheld) {
                throw new ConflictException('The refund amount exceeds the disputed withhold.');
            }

            $transfer = SellerTransfer::query()
                ->where('payment_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($transfer?->payoutItem) {
                throw new ConflictException('A paid-out transfer cannot be refunded.');
            }

            $commissionReversal = $locked->amount_paise === 0
                ? 0
                : intdiv($locked->commission_paise * $amountPaise, $locked->amount_paise);
            $sellerReversal = $amountPaise - $commissionReversal;
            $fullyRefunded = ($locked->refunded_paise + $amountPaise) >= $locked->amount_paise;

            if ($transfer) {
                $remainingReversible = $transfer->remainingReversiblePaise();

                if ($fullyRefunded) {
                    $sellerReversal = $remainingReversible;
                    $commissionReversal = $amountPaise - $sellerReversal;
                }

                if ($sellerReversal < 0 || $commissionReversal < 0 || $sellerReversal > $remainingReversible) {
                    throw new ConflictException('The refund exceeds the remaining reversible transfer amount.');
                }

                if ($sellerReversal > 0 && ! $this->transferCanReverse($transfer)) {
                    throw new ConflictException('This transfer cannot be reversed.');
                }
            }

            $created = $this->gateway->refund($locked->provider_payment_reference, $amountPaise);
            $fetched = $this->gateway->fetchRefund($created['reference']);

            if ($fetched === null || $fetched['status'] !== 'processed' || (int) $fetched['amount_paise'] !== $amountPaise) {
                throw new ConflictException('The simulated refund was not confirmed.');
            }

            try {
                $refund = Refund::query()->create([
                    'reference' => 'SIM-REFUND-'.Str::upper((string) Str::ulid()),
                    'idempotency_key' => $idempotencyKey,
                    'payment_id' => $locked->id,
                    'amount_paise' => $amountPaise,
                    'currency' => 'INR',
                    'status' => 'processed',
                    'provider_refund_reference' => $fetched['reference'],
                    'label' => 'SIMULATED',
                    'requested_by' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                return Refund::query()
                    ->where('payment_id', $locked->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->firstOrFail();
            }

            $reserved = Payment::query()
                ->whereKey($locked->id)
                ->where('refunded_paise', $locked->refunded_paise)
                ->whereRaw('refunded_paise + ? <= amount_paise', [$amountPaise])
                ->update(['refunded_paise' => $locked->refunded_paise + $amountPaise]);

            if ($reserved !== 1) {
                throw new ConflictException('The refund amount is not available.');
            }

            $clearingAccount = $withheld > 0
                ? LedgerAccount::DisputeClearing->value
                : LedgerAccount::GatewayClearing->value;

            $this->ledger->postRefund(
                $locked->refresh(),
                $amountPaise,
                $commissionReversal,
                $sellerReversal,
                $clearingAccount,
                $refund->reference,
            );

            if ($transfer && $sellerReversal > 0) {
                $this->recordTransferReversal($transfer, $refund, $sellerReversal);
            }

            $this->disputes->settleOpenDisputeAfterRefund($locked->refresh(), $actor, $fullyRefunded);

            if ($locked->status === PaymentStatus::Disputed && ! $fullyRefunded) {
                return $refund;
            }

            $status = $fullyRefunded
                ? PaymentStatus::Refunded
                : PaymentStatus::PartiallyRefunded;
            $this->states->transition($locked->refresh(), $status, $actor);

            return $refund;
        });
    }

    private function transferCanReverse(SellerTransfer $transfer): bool
    {
        return in_array($transfer->status, [
            TransferStatus::Held,
            TransferStatus::Released,
            TransferStatus::PartiallyReversed,
        ], true);
    }

    private function recordTransferReversal(SellerTransfer $transfer, Refund $refund, int $sellerReversal): void
    {
        $remaining = $transfer->fresh()->remainingReversiblePaise();

        if ($sellerReversal > $remaining) {
            throw new ConflictException('The refund exceeds the remaining reversible transfer amount.');
        }

        try {
            TransferReversal::query()->create([
                'reference' => 'SIM-REV-'.Str::upper((string) Str::ulid()),
                'seller_transfer_id' => $transfer->id,
                'refund_id' => $refund->id,
                'amount_paise' => $sellerReversal,
                'currency' => 'INR',
                'status' => 'reversed',
                'provider_reversal_reference' => 'SIM-REVREF-'.$refund->reference,
                'label' => 'SIMULATED',
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictException('A transfer reversal already exists for this refund.');
        }

        $remainingAfter = $transfer->fresh()->remainingReversiblePaise();
        $updated = SellerTransfer::query()
            ->whereKey($transfer->id)
            ->where('amount_paise', '>=', $sellerReversal)
            ->update([
                'amount_paise' => $remainingAfter,
                'status' => $remainingAfter === 0 ? TransferStatus::Reversed->value : TransferStatus::PartiallyReversed->value,
            ]);

        if ($updated !== 1) {
            throw new ConflictException('The refund exceeds the remaining reversible transfer amount.');
        }
    }
}
