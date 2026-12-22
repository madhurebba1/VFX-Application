# Phase 7.10 — Financial Security Remediation

Date: 21 December 2026

This phase remediates the critical and high-risk findings from Phase 7.9. It does not connect Razorpay or Cashfree, capture real money, pay a seller, add credentials, or configure a commission rate. Historical assignments were not rewritten. `migrate:fresh` was not run on the local database.

Documents read:

- `PHASE_7_6_PAYMENT_ARCHITECTURE_RECONCILIATION.md`
- `PHASE_7_7_ASSIGNMENT_AUTHORIZATION_HARDENING.md`
- `PHASE_7_8_PAYMENT_FOUNDATION_IMPLEMENTATION.md`
- `PHASE_7_9_FINANCIAL_FOUNDATION_AUDIT.md`

## 1. Result

The Phase 7.9 critical and high-risk findings are remediated and covered by passing tests.

**GO for another security review.**

Real payment capture remains **NO-GO**. Real payment integration remains **NO-GO**.

No real payment was processed. After the forward migration, local SQLite still has zero payment rows, zero seller accounts, zero commission rules, and zero ledger postings.

## 2. Finding resolutions

| Finding | Resolution | Passing test |
| --- | --- | --- |
| C1 Fake adapter bound in production | `PAYMENT_PROVIDER` has no default. Fake is allowed only in `local` or `testing`. Production boot throws if the provider is `fake`. Payment operations also fail closed with HTTP 503. | `test_production_rejects_the_fake_adapter`, `test_testing_environment_can_use_the_explicit_fake_adapter`, `test_missing_provider_configuration_fails_closed` |
| C2 Webhook manufactured capture evidence | Webhook processing no longer calls `simulatePayment`. Capture happens only after an independent provider fetch. A signed webhook with no prior simulated payment fails and creates no payment. Duplicate event ids remain idempotent. | `test_a_signed_webhook_cannot_forge_capture_evidence`, `test_a_webhook_captures_only_after_an_independent_provider_fetch`, `test_duplicate_and_delayed_webhooks_are_idempotent` |
| H1 Capture skipped assignment eligibility | Confirm reloads the assignment and re-runs checkout eligibility, including snapshot match, INR, seller status, and cancellation. The intent amount must still match the live assignment. Project budget is unused. | `test_capture_rejects_a_changed_snapshot`, `test_capture_rejects_a_usd_assignment_and_ignores_the_project_budget` |
| H2 Global checkout idempotency | Keys are unique per payer, assignment, and key. A replay returns the existing intent. Another payer or assignment can reuse the same key string. | `test_idempotency_keys_are_scoped_to_the_payer_and_assignment`, `test_checkout_uses_the_assignment_amount_and_blocks_a_duplicate` |
| H2/H5 concurrency and duplicate payments | One open intent per assignment is enforced by a generated unique key. Capture posting is unique per payment. SQLite busy timeout is 5000 ms. A locked database returns HTTP 409 with `retryable: true`. | `test_concurrent_checkout_creates_only_one_open_intent`, `test_a_locked_database_returns_a_retryable_response`, `test_duplicate_capture_postings_and_direct_ledger_updates_are_rejected` |
| H3 Dispute loss refunded the payment | A lost dispute records the outcome only. Payment stays `disputed`. No refund row, refund ledger posting, or transfer reversal is created. A later refund is a separate `RefundService` operation. | `test_a_lost_dispute_does_not_refund_the_payment`, `test_a_refund_is_a_separate_operation_and_is_idempotent` |
| H4 Disputed hold release | Release requires a held transfer, a captured or partially refunded payment, no open dispute, a non-cancelled assignment, and an active seller. A blocked release writes `release_blocked` to the audit log. Payout also rejects disputed or refunded payments and checks fetched transfer references. | `test_release_is_blocked_while_a_dispute_is_unresolved`, `test_multiple_released_transfers_can_share_one_payout` |
| H5 Ledger mutability and duplicate capture | Eloquent guards remain. SQLite and MySQL triggers reject direct update or delete. A second capture posting is rejected. | `test_ledger_postings_balance_and_cannot_be_edited`, `test_duplicate_capture_postings_and_direct_ledger_updates_are_rejected` |
| H6 Stale received webhooks | `retryFailed` now recovers failed events and received events whose `available_at` has passed. `payments:recover-webhooks` is scheduled every minute. | `test_stale_received_webhooks_are_recovered_after_the_delay` |
| H7 Refund idempotency and fetch | Refund locks the payment before the idempotency lookup, fetches the provider refund, and returns the existing refund on a scoped unique-key collision. | `test_a_refund_is_a_separate_operation_and_is_idempotent` |

## 3. Updated payment security architecture

```text
Browser
  -> checkout / confirm / refund / dispute
  -> cannot mark captured

Webhook
  -> verify signature
  -> store event once
  -> fetch provider object
  -> confirm only if fetch matches amount, currency, and assignment eligibility

Capture
  -> payment row owns money status
  -> one payment per intent
  -> one capture ledger posting per payment
  -> seller hold

Dispute
  -> payment disputed
  -> hold release blocked
  -> won restores captured or partially_refunded
  -> lost records outcome only

Refund
  -> separate operation
  -> provider refund + fetch
  -> ledger refund posting
  -> transfer reversal
```

Fake adapter rules:

- `PAYMENT_PROVIDER=fake` is valid only when `APP_ENV` is `local` or `testing`.
- Production boot fails if the provider is `fake`.
- An empty provider fails closed.
- No live adapter is registered.

SQLite still compiles `lockForUpdate()` to an empty string. Duplicate prevention therefore also uses unique constraints. MySQL will emit `FOR UPDATE` and the same unique constraints.

## 4. Files changed

Backend:

- `backend/config/payments.php`
- `backend/config/database.php`
- `backend/bootstrap/app.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/app/Support/Payments/PaymentAdapterGuard.php`
- `backend/app/Support/Payments/FakePaymentGateway.php`
- `backend/app/Contracts/PaymentGateway.php`
- `backend/app/Services/CheckoutService.php`
- `backend/app/Services/PaymentStateService.php`
- `backend/app/Services/WebhookService.php`
- `backend/app/Services/RefundService.php`
- `backend/app/Services/DisputeService.php`
- `backend/app/Services/TransferService.php`
- `backend/app/Services/PayoutService.php`
- `backend/app/Services/LedgerService.php`
- `backend/app/Services/SellerAccountService.php`
- `backend/app/Services/CommissionRuleService.php`
- `backend/app/Models/SellerTransfer.php`
- `backend/routes/console.php`
- `backend/database/migrations/2026_12_21_190000_harden_payment_foundation_constraints.php`
- `backend/tests/Feature/PaymentFoundationTest.php`
- `backend/tests/Feature/PaymentSecurityRemediationTest.php`
- `backend/tests/Support/concurrent_checkout_prepare.php`
- `backend/tests/Support/concurrent_checkout_worker.php`
- `backend/.env.example`
- `backend/.env` (`PAYMENT_PROVIDER=fake` set explicitly for local use)
- `backend/README.md`

The Vue application was not changed.

## 5. Migration changes

Forward migration: `backend/database/migrations/2026_12_21_190000_harden_payment_foundation_constraints.php`

- Checkout idempotency unique key is now `(payer_user_id, assignment_id, idempotency_key)`.
- Refund idempotency unique key is now `(payment_id, idempotency_key)`.
- Generated unique `open_assignment_key` allows only one open intent per assignment.
- Generated unique `capture_payment_key` allows only one capture posting per payment.
- Ledger posting and entry triggers reject update and delete.

`php artisan migrate --force` applied this migration to the local SQLite database. Assignment rows were not altered.

| id | agreed_budget | currency | status |
| --- | --- | --- | --- |
| 1 | 1200000 | USD | active |
| 2 | 1200000 | USD | completed |
| 3 | 150000 | USD | active |
| 4 | 640000 | USD | active |
| 5 | 9500000 | INR | active |

## 6. Tests executed

- `php artisan test`: **82 passed, 579 assertions**, 15.14s.
- `PaymentFoundationTest`: 11 passed.
- `PaymentSecurityRemediationTest`: 15 passed.
- `npx vue-tsc --noEmit`: exit 0.
- `npm run build`: succeeded.

The hypothetical PHPUnit commission rule remains 1000 basis points and is not a RebbaStudio rate. The local database still has no commission rule.

## 7. Remaining risks

- No live gateway adapter exists. Production payment operations stay unavailable.
- Commission rate, fee bearer, and release rule are still unset. Local checkout stays blocked without a rate. Hold release stays blocked without a release rule.
- Finance authorization failures still return HTTP 409 rather than 403.
- SQLite `lockForUpdate()` remains a no-op. Unique constraints, transactions, and the busy timeout reduce duplicate risk. A concurrent loser can still receive a retryable lock response.
- The payment suite has not been executed against MySQL.
- A lost dispute leaves the payment `disputed` until a separate refund is recorded.
- Real capture, real payouts, and production webhook secrets remain out of scope.

## 8. Decision

**GO for another security review.**

The Phase 7.9 critical and high-risk findings have passing regression tests. Another review should re-check production adapter isolation, webhook fetch-before-capture, capture eligibility, scoped idempotency, dispute and refund separation, and disputed hold release.

Real payment capture remains **NO-GO**.
