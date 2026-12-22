<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentIntentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayeeType;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Payment;
use App\Models\PaymentAuditLog;
use App\Models\PaymentIntent;
use App\Models\User;
use App\Support\CheckoutEligibility;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentStateService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly LedgerService $ledger,
        private readonly TransferService $transfers,
        private readonly SellerAccountService $sellers,
        private readonly CommissionRuleService $rules,
    ) {}

    public function confirm(PaymentIntent $intent, User $actor): PaymentIntent
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->managesProject($intent->assignment->project) && ! $actor->isFinanceAdmin()) {
            throw new ConflictException('You cannot confirm this checkout.');
        }

        return DB::transaction(function () use ($intent, $actor) {
            $locked = PaymentIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentIntentStatus::Closed && $locked->payment) {
                return $locked->load('payment');
            }

            if ($locked->status !== PaymentIntentStatus::Open || $locked->provider_order_reference === null) {
                throw new ConflictException('This checkout cannot be confirmed.');
            }

            $assignment = Assignment::query()->whereKey($locked->assignment_id)->lockForUpdate()->firstOrFail();
            $assignment->load('proposal');
            $this->assertCaptureEligibility($locked, $assignment);

            $fetched = $this->gateway->fetchPaymentForOrder($locked->provider_order_reference);

            if ($fetched === null) {
                throw new ConflictException('The simulated provider has no confirmed payment yet.');
            }

            if ($fetched['label'] !== 'SIMULATED' || $this->gateway->name() !== 'fake') {
                throw new ConflictException('The provider result is not a simulated test payment.');
            }

            if ($fetched['status'] === 'failed') {
                $locked->update(['status' => PaymentIntentStatus::Failed]);
                $this->audit($actor, $locked, 'intent_failed', PaymentIntentStatus::Open->value, PaymentIntentStatus::Failed->value);

                return $locked->refresh();
            }

            if ($fetched['status'] !== 'captured') {
                throw new ConflictException('The simulated payment is not captured.');
            }

            if ((int) $fetched['amount_paise'] !== (int) $locked->amount_paise || $fetched['currency'] !== 'INR') {
                throw new ConflictException('The fetched payment does not match the checkout amount.');
            }

            try {
                $payment = Payment::query()->create([
                    'reference' => 'SIM-PAYMENT-'.Str::upper((string) Str::ulid()),
                    'payment_intent_id' => $locked->id,
                    'assignment_id' => $locked->assignment_id,
                    'payer_user_id' => $locked->payer_user_id,
                    'payee_user_id' => $locked->payee_user_id,
                    'payee_organization_id' => $locked->payee_organization_id,
                    'payee_type' => $locked->payee_type,
                    'amount_paise' => $locked->amount_paise,
                    'commission_paise' => $locked->commission_paise,
                    'seller_payable_paise' => $locked->seller_payable_paise,
                    'currency' => 'INR',
                    'status' => PaymentStatus::Captured,
                    'provider' => $this->gateway->name(),
                    'provider_payment_reference' => $fetched['reference'],
                    'provider_fee_paise' => $fetched['fee_paise'],
                    'provider_tax_paise' => $fetched['tax_paise'],
                    'assignment_snapshot' => $locked->assignment_snapshot,
                    'label' => 'SIMULATED',
                    'captured_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $existing = Payment::query()->where('payment_intent_id', $locked->id)->first();

                if ($existing) {
                    $locked->update(['status' => PaymentIntentStatus::Closed]);

                    return $locked->load('payment');
                }

                throw new ConflictException('This checkout was already captured.');
            }

            $locked->update(['status' => PaymentIntentStatus::Closed]);
            $this->ledger->postCapture($payment);
            $this->transfers->hold($payment->load('intent.sellerAccount'));
            $this->audit($actor, $payment, 'captured', null, PaymentStatus::Captured->value);

            return $locked->load('payment.transfer.attempts');
        });
    }

    public function transition(Payment $payment, PaymentStatus $status, ?User $actor, string $source = 'service'): Payment
    {
        $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
        $allowed = [
            PaymentStatus::Captured->value => [PaymentStatus::Disputed, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded],
            PaymentStatus::PartiallyRefunded->value => [PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded, PaymentStatus::Disputed],
            PaymentStatus::Disputed->value => [PaymentStatus::Captured, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded],
        ];
        $from = $locked->status->value;

        if (! in_array($status, $allowed[$from] ?? [], true)) {
            throw new ConflictException('That payment status change is not allowed.');
        }

        $locked->update(['status' => $status]);
        $this->audit($actor, $locked, 'status', $from, $status->value, $source);

        return $locked->refresh();
    }

    private function assertCaptureEligibility(PaymentIntent $intent, Assignment $assignment): void
    {
        $payeeType = $assignment->payee_type instanceof PayeeType
            ? $assignment->payee_type
            : PayeeType::tryFrom((string) $assignment->getRawOriginal('payee_type'));
        $seller = $payeeType instanceof PayeeType
            ? $this->sellers->forPayee($payeeType, (int) $assignment->assignee_user_id, $assignment->payee_organization_id)
            : null;
        $failures = CheckoutEligibility::failures($assignment, $seller, $this->rules->current());

        if ($failures !== []) {
            throw new ConflictException($failures[0]);
        }

        if ((int) $assignment->agreed_budget !== (int) $intent->amount_paise || $assignment->currency !== 'INR' || $intent->currency !== 'INR') {
            throw new ConflictException('The assignment snapshot does not match the accepted proposal.');
        }

        if ((int) $assignment->payer_user_id !== (int) $intent->payer_user_id
            || (int) $assignment->assignee_user_id !== (int) $intent->payee_user_id) {
            throw new ConflictException('The assignment snapshot does not match the accepted proposal.');
        }
    }

    private function audit(?User $actor, object $subject, string $action, ?string $from, string $to, string $source = 'service'): void
    {
        PaymentAuditLog::query()->create([
            'actor_user_id' => $actor?->id,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'source' => $source,
        ]);
    }
}
