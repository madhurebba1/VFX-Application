<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\AssignmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\TransferAttemptStatus;
use App\Enums\TransferStatus;
use App\Exceptions\ConflictException;
use App\Models\Payment;
use App\Models\PaymentAuditLog;
use App\Models\SellerTransfer;
use App\Models\TransferAttempt;
use App\Models\User;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransferService
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function hold(Payment $payment): SellerTransfer
    {
        PaymentAdapterGuard::assertUsable();

        return DB::transaction(function () use ($payment) {
            $existing = SellerTransfer::query()->where('payment_id', $payment->id)->first();

            if ($existing) {
                return $existing;
            }

            $transfer = SellerTransfer::query()->create([
                'reference' => 'SIM-TRANSFER-'.Str::upper((string) Str::ulid()),
                'payment_id' => $payment->id,
                'seller_account_id' => $payment->intent->seller_account_id,
                'amount_paise' => $payment->seller_payable_paise,
                'original_amount_paise' => $payment->seller_payable_paise,
                'currency' => 'INR',
                'status' => TransferStatus::HoldPending,
                'label' => 'SIMULATED',
            ]);

            return $this->submit($transfer);
        });
    }

    public function retry(SellerTransfer $transfer, User $actor): SellerTransfer
    {
        if (! $actor->isFinanceAdmin()) {
            throw new ConflictException('Only a finance administrator can retry a simulated transfer.');
        }

        return DB::transaction(function () use ($transfer) {
            $locked = SellerTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $open = $locked->attempts()->whereIn('status', [
                TransferAttemptStatus::Created->value,
                TransferAttemptStatus::Submitted->value,
                TransferAttemptStatus::Unknown->value,
            ])->latest('id')->first();

            if ($open && $open->status === TransferAttemptStatus::Unknown) {
                $fetched = $open->provider_transfer_reference
                    ? $this->gateway->fetchTransfer($open->provider_transfer_reference)
                    : null;

                if ($fetched === null) {
                    throw new ConflictException('The previous transfer attempt must be fetched before a retry.');
                }

                if (in_array($fetched['status'], ['held', 'released', 'confirmed'], true)) {
                    $open->update([
                        'status' => TransferAttemptStatus::Confirmed,
                        'resolved_at' => now(),
                    ]);
                    $locked->update(['status' => TransferStatus::Held, 'failure_reason' => null]);

                    return $locked->refresh();
                }

                if ($fetched['status'] !== 'failed') {
                    throw new ConflictException('The previous transfer attempt is still unresolved.');
                }

                $open->update([
                    'status' => TransferAttemptStatus::Failed,
                    'failure_reason' => 'provider_failed',
                    'resolved_at' => now(),
                ]);
            } elseif ($open) {
                throw new ConflictException('A transfer attempt is already open.');
            }

            return $this->submit($locked);
        });
    }

    public function markNextAttemptTimedOut(SellerTransfer $transfer): SellerTransfer
    {
        $transfer->update(['failure_reason' => 'simulate_timeout']);

        return $transfer;
    }

    public function release(SellerTransfer $transfer, User $actor): SellerTransfer
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->isFinanceAdmin()) {
            throw new ConflictException('Only a finance administrator can release a simulated hold.');
        }

        if (config('payments.release_rule') === null || config('payments.release_rule') === '') {
            throw new ConflictException('A release rule has not been decided.');
        }

        try {
            return DB::transaction(function () use ($transfer, $actor) {
                $locked = SellerTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
                $locked->load('sellerAccount');
                $payment = Payment::query()->whereKey($locked->payment_id)->lockForUpdate()->firstOrFail();
                $payment->load('assignment');

                $this->assertReleaseAllowed($locked, $payment);

                $attempt = $locked->attempts()->where('status', TransferAttemptStatus::Confirmed)->latest('id')->first();

                if ($attempt === null || $attempt->provider_transfer_reference === null) {
                    throw new ConflictException('The held transfer has no confirmed provider reference.');
                }

                $this->gateway->releaseHold($attempt->provider_transfer_reference);
                $from = $locked->status->value;
                $locked->update([
                    'status' => TransferStatus::Released,
                    'released_at' => $locked->released_at ?? now(),
                ]);
                $this->audit($actor, $locked, 'released', $from, TransferStatus::Released->value);

                return $locked->refresh();
            });
        } catch (ConflictException $exception) {
            $this->audit($actor, $transfer, 'release_blocked', $transfer->status->value, $transfer->status->value);
            throw $exception;
        }
    }

    private function assertReleaseAllowed(SellerTransfer $transfer, Payment $payment): void
    {
        $releasable = $transfer->status === TransferStatus::Held
            || ($transfer->status === TransferStatus::PartiallyReversed && ! $transfer->wasReleased());

        if (! $releasable || $transfer->remainingReversiblePaise() < 1) {
            throw new ConflictException('Only a held transfer can be released.');
        }

        if (! in_array($payment->status, [PaymentStatus::Captured, PaymentStatus::PartiallyRefunded], true)) {
            throw new ConflictException('A hold cannot be released while the payment is disputed or refunded.');
        }

        if ($payment->disputes()->where('status', 'open')->exists()) {
            throw new ConflictException('A hold cannot be released while a dispute is unresolved.');
        }

        if ($payment->assignment?->status === AssignmentStatus::Cancelled) {
            throw new ConflictException('A cancelled assignment cannot release a hold.');
        }

        if ($transfer->sellerAccount === null || ! $transfer->sellerAccount->isActive()) {
            throw new ConflictException('The seller account is not active.');
        }
    }

    private function submit(SellerTransfer $transfer): SellerTransfer
    {
        $number = ((int) $transfer->attempts()->max('attempt_number')) + 1;
        $attempt = TransferAttempt::query()->create([
            'seller_transfer_id' => $transfer->id,
            'attempt_number' => $number,
            'status' => TransferAttemptStatus::Submitted,
            'submitted_at' => now(),
        ]);
        $result = $this->gateway->createHeldTransfer($transfer->fresh(), $transfer->sellerAccount->reference);
        $status = $result['status'] === 'unknown' ? TransferAttemptStatus::Unknown : TransferAttemptStatus::Confirmed;
        $attempt->update([
            'status' => $status,
            'provider_transfer_reference' => $result['reference'],
            'provider_response_reference' => $result['reference'],
            'failure_reason' => $status === TransferAttemptStatus::Unknown ? 'timeout' : null,
            'resolved_at' => $status === TransferAttemptStatus::Confirmed ? now() : null,
        ]);
        $transfer->update([
            'status' => $status === TransferAttemptStatus::Unknown ? TransferStatus::Failed : TransferStatus::Held,
            'failure_reason' => $status === TransferAttemptStatus::Unknown ? 'timeout' : null,
        ]);

        return $transfer->refresh();
    }

    private function audit(User $actor, SellerTransfer $transfer, string $action, string $from, string $to): void
    {
        PaymentAuditLog::query()->create([
            'actor_user_id' => $actor->id,
            'subject_type' => SellerTransfer::class,
            'subject_id' => $transfer->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'source' => 'service',
        ]);
    }
}
