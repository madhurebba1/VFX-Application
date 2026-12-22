<?php

namespace App\Services;

use App\Enums\LedgerAccount;
use App\Exceptions\ConflictException;
use App\Models\LedgerEntry;
use App\Models\LedgerPosting;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LedgerService
{
    /**
     * @param  list<array{account: string, side: string, amount_paise: int}>  $lines
     */
    public function post(string $eventType, array $lines, ?Payment $payment = null, ?string $reason = null, ?int $reversesPostingId = null): LedgerPosting
    {
        return DB::transaction(function () use ($eventType, $lines, $payment, $reason, $reversesPostingId) {
            $debit = 0;
            $credit = 0;

            foreach ($lines as $line) {
                if (($line['amount_paise'] ?? 0) < 1 || ! in_array($line['side'], ['debit', 'credit'], true)) {
                    throw new ConflictException('A ledger line must be a positive debit or credit in paise.');
                }

                if (LedgerAccount::tryFrom($line['account']) === null) {
                    throw new ConflictException('Unknown ledger account.');
                }

                if ($line['side'] === 'debit') {
                    $debit += $line['amount_paise'];
                } else {
                    $credit += $line['amount_paise'];
                }
            }

            if ($debit !== $credit || $debit === 0) {
                throw new ConflictException('A ledger posting must balance in INR paise.');
            }

            $posting = LedgerPosting::query()->create([
                'reference' => 'SIM-LEDGER-'.Str::upper((string) Str::ulid()),
                'event_type' => $eventType,
                'payment_id' => $payment?->id,
                'reverses_posting_id' => $reversesPostingId,
                'currency' => 'INR',
                'label' => 'SIMULATED',
                'reason' => $reason,
                'posted_at' => now(),
            ]);

            foreach ($lines as $line) {
                LedgerEntry::query()->create([
                    'ledger_posting_id' => $posting->id,
                    'account' => $line['account'],
                    'side' => $line['side'],
                    'amount_paise' => $line['amount_paise'],
                    'currency' => 'INR',
                ]);
            }

            return $posting->load('entries');
        });
    }

    public function postCapture(Payment $payment): LedgerPosting
    {
        $existing = LedgerPosting::query()
            ->where('payment_id', $payment->id)
            ->where('event_type', 'capture')
            ->first();

        if ($existing) {
            throw new ConflictException('A capture posting already exists for this payment.');
        }

        $lines = [
            ['account' => LedgerAccount::GatewayClearing->value, 'side' => 'debit', 'amount_paise' => $payment->amount_paise],
            ['account' => LedgerAccount::SellerPayable->value, 'side' => 'credit', 'amount_paise' => $payment->seller_payable_paise],
        ];

        if ($payment->commission_paise > 0) {
            $lines[] = ['account' => LedgerAccount::PlatformCommission->value, 'side' => 'credit', 'amount_paise' => $payment->commission_paise];
        }

        return $this->post('capture', $lines, $payment);
    }

    public function postGatewayFee(Payment $payment, int $feePaise, int $taxPaise, string $bearer): LedgerPosting
    {
        $total = $feePaise + $taxPaise;

        if ($bearer === 'platform') {
            return $this->post('gateway_fee', [
                ['account' => LedgerAccount::GatewayFeeExpense->value, 'side' => 'debit', 'amount_paise' => $feePaise],
                ['account' => LedgerAccount::GatewayTaxExpense->value, 'side' => 'debit', 'amount_paise' => $taxPaise],
                ['account' => LedgerAccount::GatewayClearing->value, 'side' => 'credit', 'amount_paise' => $total],
            ], $payment);
        }

        if ($bearer === 'seller') {
            return $this->post('gateway_fee', [
                ['account' => LedgerAccount::SellerPayable->value, 'side' => 'debit', 'amount_paise' => $total],
                ['account' => LedgerAccount::GatewayClearing->value, 'side' => 'credit', 'amount_paise' => $total],
            ], $payment);
        }

        throw new ConflictException('Gateway fee posting is blocked until the fee bearer is decided.');
    }

    public function postRefund(
        Payment $payment,
        int $refundPaise,
        int $commissionReversal,
        int $sellerReversal,
        ?string $clearingAccount = null,
        ?string $reason = null,
    ): LedgerPosting {
        if ($reason !== null) {
            $existing = LedgerPosting::query()
                ->where('payment_id', $payment->id)
                ->where('event_type', 'refund')
                ->where('reason', $reason)
                ->first();

            if ($existing) {
                throw new ConflictException('A refund posting already exists for this refund.');
            }
        }

        $account = $clearingAccount ?? LedgerAccount::GatewayClearing->value;

        if (! in_array($account, [LedgerAccount::GatewayClearing->value, LedgerAccount::DisputeClearing->value], true)) {
            throw new ConflictException('A refund must clear gateway or dispute funds.');
        }

        $lines = [
            ['account' => $account, 'side' => 'credit', 'amount_paise' => $refundPaise],
        ];

        if ($sellerReversal > 0) {
            $lines[] = ['account' => LedgerAccount::SellerPayable->value, 'side' => 'debit', 'amount_paise' => $sellerReversal];
        }

        if ($commissionReversal > 0) {
            $lines[] = ['account' => LedgerAccount::PlatformCommission->value, 'side' => 'debit', 'amount_paise' => $commissionReversal];
        }

        return $this->post('refund', $lines, $payment, $reason);
    }

    public function accountBalance(Payment $payment, LedgerAccount $account): int
    {
        $rows = LedgerEntry::query()
            ->whereIn('ledger_posting_id', LedgerPosting::query()->where('payment_id', $payment->id)->pluck('id'))
            ->where('account', $account->value)
            ->get();

        return (int) $rows->where('side', 'debit')->sum('amount_paise')
            - (int) $rows->where('side', 'credit')->sum('amount_paise');
    }

    public function postDisputeHold(Payment $payment, int $amountPaise): LedgerPosting
    {
        return $this->post('dispute', [
            ['account' => LedgerAccount::DisputeClearing->value, 'side' => 'debit', 'amount_paise' => $amountPaise],
            ['account' => LedgerAccount::GatewayClearing->value, 'side' => 'credit', 'amount_paise' => $amountPaise],
        ], $payment);
    }

    public function postDisputeWon(Payment $payment, int $amountPaise): LedgerPosting
    {
        return $this->post('dispute_won', [
            ['account' => LedgerAccount::GatewayClearing->value, 'side' => 'debit', 'amount_paise' => $amountPaise],
            ['account' => LedgerAccount::DisputeClearing->value, 'side' => 'credit', 'amount_paise' => $amountPaise],
        ], $payment);
    }

    public function postPayout(Payment $payment, int $amountPaise): LedgerPosting
    {
        return $this->post('payout', [
            ['account' => LedgerAccount::SellerPayable->value, 'side' => 'debit', 'amount_paise' => $amountPaise],
            ['account' => LedgerAccount::GatewayClearing->value, 'side' => 'credit', 'amount_paise' => $amountPaise],
            ['account' => LedgerAccount::SellerSettled->value, 'side' => 'debit', 'amount_paise' => $amountPaise],
            ['account' => LedgerAccount::SellerSettled->value, 'side' => 'credit', 'amount_paise' => $amountPaise],
        ], $payment);
    }

    public function reverse(LedgerPosting $posting, string $reason): LedgerPosting
    {
        $lines = $posting->entries->map(fn (LedgerEntry $entry) => [
            'account' => $entry->account,
            'side' => $entry->side === 'debit' ? 'credit' : 'debit',
            'amount_paise' => $entry->amount_paise,
        ])->all();

        return $this->post('reversal', $lines, $posting->payment, $reason, $posting->id);
    }
}
