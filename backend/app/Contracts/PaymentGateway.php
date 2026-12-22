<?php

namespace App\Contracts;

use App\Models\PaymentIntent;
use App\Models\SellerTransfer;

interface PaymentGateway
{
    public function name(): string;

    /**
     * @return array{reference: string, status: string, label: string}
     */
    public function createCheckout(PaymentIntent $intent): array;

    /**
     * @return array{reference: string, order_reference: string, status: string, amount_paise: int, currency: string, fee_paise: int|null, tax_paise: int|null, label: string}|null
     */
    public function fetchPaymentForOrder(string $orderReference): ?array;

    /**
     * @return array{reference: string, status: string, label: string}
     */
    public function createHeldTransfer(SellerTransfer $transfer, string $sellerReference): array;

    /**
     * @return array{reference: string, status: string, label: string}|null
     */
    public function fetchTransfer(string $transferReference): ?array;

    /**
     * @return array{reference: string, status: string, label: string}
     */
    public function releaseHold(string $transferReference): array;

    /**
     * @return array{reference: string, status: string, amount_paise: int, label: string}
     */
    public function refund(string $paymentReference, int $amountPaise): array;

    /**
     * @return array{reference: string, status: string, amount_paise: int, label: string}|null
     */
    public function fetchRefund(string $refundReference): ?array;

    /**
     * @return array{reference: string, status: string, amount_paise: int, transfer_references: list<string>, utr: string|null, label: string}
     */
    public function settle(array $transferReferences, int $amountPaise): array;

    /**
     * @return array{reference: string, status: string, amount_paise: int, transfer_references: list<string>, utr: string|null, label: string}|null
     */
    public function fetchSettlement(string $settlementReference): ?array;
}
