<?php

namespace App\Support\Payments;

use App\Contracts\PaymentGateway;
use App\Models\FakeGatewayRecord;
use App\Models\PaymentIntent;
use App\Models\SellerTransfer;
use Illuminate\Support\Str;

class FakePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function createCheckout(PaymentIntent $intent): array
    {
        $reference = 'SIM-ORDER-'.$intent->reference;
        FakeGatewayRecord::query()->updateOrCreate(
            ['reference' => $reference],
            [
                'kind' => 'order',
                'status' => 'created',
                'amount_paise' => $intent->amount_paise,
                'currency' => $intent->currency,
                'payload' => ['intent_reference' => $intent->reference, 'outcome' => 'pending'],
                'label' => 'SIMULATED',
            ],
        );

        return ['reference' => $reference, 'status' => 'created', 'label' => 'SIMULATED'];
    }

    public function simulatePayment(string $orderReference, string $outcome, ?int $delaySeconds = null): array
    {
        $order = FakeGatewayRecord::query()->where('reference', $orderReference)->where('kind', 'order')->firstOrFail();
        $paymentReference = 'SIM-PAY-'.$order->payload['intent_reference'];
        $availableAt = $delaySeconds ? now()->addSeconds($delaySeconds) : now();

        FakeGatewayRecord::query()->updateOrCreate(
            ['reference' => $paymentReference],
            [
                'kind' => 'payment',
                'status' => $outcome,
                'amount_paise' => $order->amount_paise,
                'currency' => $order->currency,
                'payload' => [
                    'order_reference' => $orderReference,
                    'fee_paise' => null,
                    'tax_paise' => null,
                ],
                'label' => 'SIMULATED',
                'available_at' => $availableAt,
            ],
        );

        $order->update(['status' => $outcome === 'captured' ? 'paid' : $outcome]);

        return [
            'reference' => $paymentReference,
            'order_reference' => $orderReference,
            'status' => $outcome,
            'amount_paise' => (int) $order->amount_paise,
            'currency' => (string) $order->currency,
            'label' => 'SIMULATED',
        ];
    }

    public function fetchPaymentForOrder(string $orderReference): ?array
    {
        $payment = FakeGatewayRecord::query()
            ->where('kind', 'payment')
            ->where('payload->order_reference', $orderReference)
            ->first();

        if ($payment === null) {
            return null;
        }

        if ($payment->available_at !== null && $payment->available_at->isFuture()) {
            return null;
        }

        return [
            'reference' => $payment->reference,
            'order_reference' => $orderReference,
            'status' => $payment->status,
            'amount_paise' => (int) $payment->amount_paise,
            'currency' => (string) $payment->currency,
            'fee_paise' => $payment->payload['fee_paise'] ?? null,
            'tax_paise' => $payment->payload['tax_paise'] ?? null,
            'label' => 'SIMULATED',
        ];
    }

    public function createHeldTransfer(SellerTransfer $transfer, string $sellerReference): array
    {
        $outcome = $transfer->failure_reason === 'simulate_timeout' ? 'unknown' : 'held';
        $reference = 'SIM-TR-'.$transfer->reference.'-'.($transfer->attempts()->count() + 1);

        FakeGatewayRecord::query()->create([
            'kind' => 'transfer',
            'reference' => $reference,
            'status' => $outcome,
            'amount_paise' => $transfer->amount_paise,
            'currency' => $transfer->currency,
            'payload' => [
                'seller_reference' => $sellerReference,
                'transfer_reference' => $transfer->reference,
            ],
            'label' => 'SIMULATED',
        ]);

        return ['reference' => $reference, 'status' => $outcome, 'label' => 'SIMULATED'];
    }

    public function fetchTransfer(string $transferReference): ?array
    {
        $record = FakeGatewayRecord::query()->where('kind', 'transfer')->where('reference', $transferReference)->first();

        if ($record === null) {
            return null;
        }

        return ['reference' => $record->reference, 'status' => $record->status, 'label' => 'SIMULATED'];
    }

    public function confirmUnknownTransfer(string $transferReference): void
    {
        FakeGatewayRecord::query()
            ->where('kind', 'transfer')
            ->where('reference', $transferReference)
            ->update(['status' => 'held']);
    }

    public function releaseHold(string $transferReference): array
    {
        $record = FakeGatewayRecord::query()->where('kind', 'transfer')->where('reference', $transferReference)->firstOrFail();
        $record->update(['status' => 'released']);

        return ['reference' => $record->reference, 'status' => 'released', 'label' => 'SIMULATED'];
    }

    public function refund(string $paymentReference, int $amountPaise): array
    {
        $reference = 'SIM-RF-'.Str::upper(Str::random(10));
        FakeGatewayRecord::query()->create([
            'kind' => 'refund',
            'reference' => $reference,
            'status' => 'processed',
            'amount_paise' => $amountPaise,
            'currency' => 'INR',
            'payload' => ['payment_reference' => $paymentReference],
            'label' => 'SIMULATED',
        ]);

        return ['reference' => $reference, 'status' => 'processed', 'amount_paise' => $amountPaise, 'label' => 'SIMULATED'];
    }

    public function fetchRefund(string $refundReference): ?array
    {
        $record = FakeGatewayRecord::query()->where('kind', 'refund')->where('reference', $refundReference)->first();

        if ($record === null) {
            return null;
        }

        return [
            'reference' => $record->reference,
            'status' => $record->status,
            'amount_paise' => (int) $record->amount_paise,
            'label' => 'SIMULATED',
        ];
    }

    public function settle(array $transferReferences, int $amountPaise): array
    {
        $reference = 'SIM-PO-'.Str::upper(Str::random(10));
        FakeGatewayRecord::query()->create([
            'kind' => 'payout',
            'reference' => $reference,
            'status' => 'settled',
            'amount_paise' => $amountPaise,
            'currency' => 'INR',
            'payload' => ['transfer_references' => array_values($transferReferences), 'utr' => 'SIM-UTR-'.Str::upper(Str::random(8))],
            'label' => 'SIMULATED',
        ]);

        return [
            'reference' => $reference,
            'status' => 'settled',
            'amount_paise' => $amountPaise,
            'transfer_references' => array_values($transferReferences),
            'utr' => FakeGatewayRecord::query()->where('reference', $reference)->first()?->payload['utr'] ?? null,
            'label' => 'SIMULATED',
        ];
    }

    public function fetchSettlement(string $settlementReference): ?array
    {
        $record = FakeGatewayRecord::query()->where('kind', 'payout')->where('reference', $settlementReference)->first();

        if ($record === null) {
            return null;
        }

        return [
            'reference' => $record->reference,
            'status' => $record->status,
            'amount_paise' => (int) $record->amount_paise,
            'transfer_references' => $record->payload['transfer_references'] ?? [],
            'utr' => $record->payload['utr'] ?? null,
            'label' => 'SIMULATED',
        ];
    }
}
