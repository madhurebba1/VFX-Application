<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->char('currency', 3);
            $table->string('basis');
            $table->unsignedInteger('rate_bps')->nullable();
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();
            $table->boolean('active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('seller_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('seller_type');
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider');
            $table->string('provider_account_reference')->nullable();
            $table->string('onboarding_status');
            $table->string('verification_status');
            $table->string('label');
            $table->timestamps();
            $table->unique(['provider', 'user_id']);
            $table->unique(['provider', 'organization_id']);
        });

        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('idempotency_key')->unique();
            $table->foreignId('assignment_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('commission_rule_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('commission_rule_version')->nullable();
            $table->foreignId('payer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payer_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignId('payee_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payee_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('payee_type');
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('commission_paise');
            $table->unsignedBigInteger('seller_payable_paise');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('snapshot_version');
            $table->json('assignment_snapshot');
            $table->string('status');
            $table->string('provider');
            $table->string('provider_order_reference')->nullable()->unique();
            $table->string('label');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('payment_intent_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained()->restrictOnDelete();
            $table->foreignId('payer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payee_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payee_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('payee_type');
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('commission_paise');
            $table->unsignedBigInteger('seller_payable_paise');
            $table->unsignedBigInteger('refunded_paise')->default(0);
            $table->char('currency', 3);
            $table->string('status');
            $table->string('provider');
            $table->string('provider_payment_reference')->unique();
            $table->unsignedBigInteger('provider_fee_paise')->nullable();
            $table->unsignedBigInteger('provider_tax_paise')->nullable();
            $table->json('assignment_snapshot');
            $table->string('label');
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('seller_account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3);
            $table->string('status');
            $table->string('failure_reason')->nullable();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('transfer_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_transfer_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('status');
            $table->string('provider_transfer_reference')->nullable()->unique();
            $table->string('provider_response_reference')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['seller_transfer_id', 'attempt_number']);
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('seller_account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3);
            $table->string('status');
            $table->string('provider_settlement_reference')->nullable()->unique();
            $table->string('utr')->nullable();
            $table->string('failure_reason')->nullable();
            $table->string('label');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payout_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_transfer_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->timestamps();
            $table->unique('seller_transfer_id');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('idempotency_key')->unique();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3);
            $table->string('status');
            $table->string('provider_refund_reference')->nullable()->unique();
            $table->string('failure_reason')->nullable();
            $table->string('label');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('assignment_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3);
            $table->string('status');
            $table->string('outcome')->nullable();
            $table->string('label');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('transfer_reversals', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('seller_transfer_id')->constrained()->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3);
            $table->string('status');
            $table->string('provider_reversal_reference')->nullable()->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('ledger_postings', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('event_type');
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reverses_posting_id')->nullable()->constrained('ledger_postings')->restrictOnDelete();
            $table->char('currency', 3);
            $table->string('label');
            $table->string('reason')->nullable();
            $table->timestamp('posted_at');
            $table->timestamps();
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ledger_posting_id')->constrained()->restrictOnDelete();
            $table->string('account');
            $table->string('side');
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3);
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('event_id');
            $table->string('event_type');
            $table->string('idempotency_key')->unique();
            $table->string('payload_hash');
            $table->json('payload');
            $table->string('status');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('failure_reason')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });

        Schema::create('payment_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('action');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->string('source');
            $table->timestamps();
        });

        Schema::create('fake_gateway_records', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('reference')->unique();
            $table->string('status');
            $table->unsignedBigInteger('amount_paise')->nullable();
            $table->char('currency', 3)->nullable();
            $table->json('payload')->nullable();
            $table->string('label');
            $table->timestamp('available_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fake_gateway_records');
        Schema::dropIfExists('payment_audit_logs');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_postings');
        Schema::dropIfExists('transfer_reversals');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payout_items');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('transfer_attempts');
        Schema::dropIfExists('seller_transfers');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('seller_accounts');
        Schema::dropIfExists('commission_rules');
    }
};
