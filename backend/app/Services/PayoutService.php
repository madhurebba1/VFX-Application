<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Enums\TransferStatus;
use App\Exceptions\ConflictException;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PayoutItem;
use App\Models\SellerTransfer;
use App\Models\User;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayoutService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * @param  list<int>  $transferIds
     */
    public function settle(User $actor, array $transferIds): Payout
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->isFinanceAdmin()) {
            throw new ConflictException('Only a finance administrator can record a simulated settlement.');
        }

        return DB::transaction(function () use ($transferIds) {
            $ids = array_values(array_unique($transferIds));
            $transfers = SellerTransfer::query()->whereIn('id', $ids)->orderBy('id')->get();

            if ($transfers->count() !== count($ids) || $transfers->isEmpty()) {
                throw new ConflictException('The selected transfers cannot be settled together.');
            }

            $paymentIds = $transfers->pluck('payment_id')->unique()->sort()->values();
            Payment::query()->whereIn('id', $paymentIds)->orderBy('id')->lockForUpdate()->get();
            $transfers = SellerTransfer::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            $sellerId = $transfers->first()->seller_account_id;

            foreach ($transfers as $transfer) {
                $transfer->load(['payment.disputes', 'payoutItem']);
                $payment = Payment::query()->whereKey($transfer->payment_id)->firstOrFail();

                if ($transfer->seller_account_id !== $sellerId) {
                    throw new ConflictException('Only released transfers for one seller can be grouped into a payout.');
                }

                if ($transfer->status === TransferStatus::Reversed || $transfer->remainingReversiblePaise() < 1) {
                    throw new ConflictException('A fully reversed transfer cannot be paid out.');
                }

                if (! $transfer->isPayoutEligible()) {
                    throw new ConflictException('Only released transfers for one seller can be grouped into a payout.');
                }

                if ($transfer->payoutItem) {
                    throw new ConflictException('A transfer can belong to only one payout.');
                }

                if (! in_array($payment->status, [PaymentStatus::Captured, PaymentStatus::PartiallyRefunded], true)) {
                    throw new ConflictException('A disputed or refunded payment cannot be paid out.');
                }

                if ($payment->disputes()->where('status', 'open')->exists()) {
                    throw new ConflictException('A transfer cannot be paid out while a dispute is unresolved.');
                }
            }

            $references = $this->providerReferences($transfers);
            $amount = (int) $transfers->sum(fn (SellerTransfer $transfer) => $transfer->remainingReversiblePaise());
            $settlement = $this->gateway->settle($references, $amount);
            $fetched = $this->gateway->fetchSettlement($settlement['reference']);

            if ($fetched === null || $fetched['status'] !== 'settled' || (int) $fetched['amount_paise'] !== $amount) {
                throw new ConflictException('The simulated settlement was not confirmed.');
            }

            $fetchedReferences = array_values($fetched['transfer_references'] ?? []);
            sort($fetchedReferences);
            $expectedReferences = $references;
            sort($expectedReferences);

            if ($fetchedReferences !== $expectedReferences) {
                throw new ConflictException('The simulated settlement does not match the selected transfers.');
            }

            $payout = Payout::query()->create([
                'reference' => 'SIM-PAYOUT-'.Str::upper((string) Str::ulid()),
                'seller_account_id' => $sellerId,
                'amount_paise' => $amount,
                'currency' => 'INR',
                'status' => PayoutStatus::Settled,
                'provider_settlement_reference' => $fetched['reference'],
                'utr' => $fetched['utr'],
                'label' => 'SIMULATED',
                'settled_at' => now(),
            ]);

            foreach ($transfers as $transfer) {
                $payable = $transfer->remainingReversiblePaise();
                PayoutItem::query()->create([
                    'payout_id' => $payout->id,
                    'seller_transfer_id' => $transfer->id,
                    'amount_paise' => $payable,
                ]);
                $this->ledger->postPayout($transfer->payment, $payable);
            }

            return $payout->load('items');
        });
    }

    /**
     * @param  Collection<int, SellerTransfer>  $transfers
     * @return list<string>
     */
    private function providerReferences(Collection $transfers): array
    {
        return $transfers->map(function (SellerTransfer $transfer) {
            $reference = $transfer->attempts()->whereNotNull('provider_transfer_reference')->latest('id')->value('provider_transfer_reference');

            if (! is_string($reference)) {
                throw new ConflictException('A released transfer is missing its provider reference.');
            }

            return $reference;
        })->all();
    }
}
