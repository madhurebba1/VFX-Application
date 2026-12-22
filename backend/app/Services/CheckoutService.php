<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentIntentStatus;
use App\Enums\PayeeType;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\PaymentAuditLog;
use App\Models\PaymentIntent;
use App\Models\User;
use App\Support\CheckoutEligibility;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly SellerAccountService $sellers,
        private readonly CommissionRuleService $rules,
    ) {}

    public function start(Assignment $assignment, User $actor, string $idempotencyKey): PaymentIntent
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->managesProject($assignment->project)) {
            throw new ConflictException('You cannot start checkout for this assignment.');
        }

        return DB::transaction(function () use ($assignment, $actor, $idempotencyKey) {
            $locked = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            $locked->load('proposal');
            $payeeType = $locked->payee_type instanceof PayeeType ? $locked->payee_type : PayeeType::tryFrom((string) $locked->getRawOriginal('payee_type'));
            $seller = $payeeType instanceof PayeeType
                ? $this->sellers->forPayee($payeeType, (int) $locked->assignee_user_id, $locked->payee_organization_id)
                : null;
            $rule = $this->rules->current();
            $failures = CheckoutEligibility::failures($locked, $seller, $rule);

            if ($failures !== []) {
                throw new ConflictException($failures[0]);
            }

            $existing = PaymentIntent::query()
                ->where('payer_user_id', $locked->payer_user_id)
                ->where('assignment_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing->load('payment');
            }

            $open = PaymentIntent::query()
                ->where('assignment_id', $locked->id)
                ->whereIn('status', [PaymentIntentStatus::Open->value, PaymentIntentStatus::Closed->value])
                ->lockForUpdate()
                ->get();

            foreach ($open as $intent) {
                $payment = $intent->payment;
                if ($intent->status === PaymentIntentStatus::Open || ($payment && $payment->status->value !== 'refunded')) {
                    throw new ConflictException('This assignment already has an open checkout.');
                }
            }

            $commission = intdiv((int) $locked->agreed_budget * (int) $rule->rate_bps, 10000);
            $sellerPayable = (int) $locked->agreed_budget - $commission;

            try {
                $intent = PaymentIntent::query()->create([
                    'reference' => 'SIM-INTENT-'.Str::upper((string) Str::ulid()),
                    'idempotency_key' => $idempotencyKey,
                    'assignment_id' => $locked->id,
                    'seller_account_id' => $seller->id,
                    'commission_rule_id' => $rule->id,
                    'commission_rule_version' => $rule->version,
                    'payer_user_id' => $locked->payer_user_id,
                    'payer_organization_id' => $locked->organization_id,
                    'payee_user_id' => $locked->assignee_user_id,
                    'payee_organization_id' => $locked->payee_organization_id,
                    'payee_type' => $payeeType,
                    'amount_paise' => $locked->agreed_budget,
                    'commission_paise' => $commission,
                    'seller_payable_paise' => $sellerPayable,
                    'currency' => 'INR',
                    'snapshot_version' => $locked->snapshot_version,
                    'assignment_snapshot' => [
                        'assignment_id' => $locked->id,
                        'proposal_id' => $locked->proposal_id,
                        'agreed_budget' => $locked->agreed_budget,
                        'currency' => $locked->currency,
                        'payer_user_id' => $locked->payer_user_id,
                        'assignee_user_id' => $locked->assignee_user_id,
                        'payee_organization_id' => $locked->payee_organization_id,
                        'payee_type' => $payeeType->value,
                        'accepted_at' => $locked->accepted_at?->toIso8601String(),
                    ],
                    'status' => PaymentIntentStatus::Open,
                    'provider' => $this->gateway->name(),
                    'label' => 'SIMULATED',
                ]);
            } catch (UniqueConstraintViolationException) {
                $replay = PaymentIntent::query()
                    ->where('payer_user_id', $locked->payer_user_id)
                    ->where('assignment_id', $locked->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($replay) {
                    return $replay->load('payment');
                }

                throw new ConflictException('This assignment already has an open checkout.');
            }

            $order = $this->gateway->createCheckout($intent);
            $intent->update(['provider_order_reference' => $order['reference']]);

            PaymentAuditLog::query()->create([
                'actor_user_id' => $actor->id,
                'subject_type' => PaymentIntent::class,
                'subject_id' => $intent->id,
                'action' => 'checkout_opened',
                'from_status' => null,
                'to_status' => PaymentIntentStatus::Open->value,
                'source' => 'api',
            ]);

            return $intent->refresh();
        });
    }
}
