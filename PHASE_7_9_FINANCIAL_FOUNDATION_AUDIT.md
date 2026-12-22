# Phase 7.9 — Financial Foundation Security and Integrity Audit

Date: 21 December 2026

Independent audit of the Phase 7.8 payment foundation. Application code, migrations, and existing database records were not changed. No gateway was configured. No credential was added. No real transaction was processed. `migrate:fresh` was not run on the local database.

Documents read:

- `PHASE_7_1_REPORT.md`
- `PHASE_7_2_PAYMENT_ARCHITECTURE.md`
- `PHASE_7_3_PAYMENT_READINESS.md`
- `PHASE_7_4_PAYMENT_FOUNDATION.md`
- `PHASE_7_5_FOUNDATION_REVIEW.md`
- `PHASE_7_6_PAYMENT_ARCHITECTURE_RECONCILIATION.md`
- `PHASE_7_7_ASSIGNMENT_AUTHORIZATION_HARDENING.md`
- `PHASE_7_8_PAYMENT_FOUNDATION_IMPLEMENTATION.md`

Implementation inspected: Laravel migrations, models, services, policies, API controllers, Filament resources, payment routes, `config/payments.php`, `AppServiceProvider`, and `PaymentFoundationTest`.

## 1. Decision

**NO-GO.**

Real payment integration is not safe to begin. Real payment capture remains **NO-GO**.

The simulated foundation has useful controls: checkout reads the assignment snapshot, browser capture is rejected, webhook signatures fail closed when the secret is empty, duplicate event ids are stored once, ledger postings must balance, and a platform administrator cannot read a payment. Those controls are not enough. Capture proof can be manufactured by the webhook handler, the fake adapter is the default in every environment including production, capture does not re-check the assignment snapshot, and several money paths are unsafe under concurrency or dispute.

Phase 7.8 stated that checkout and capture re-check the snapshot. Checkout does. Capture does not.

## 2. Local database after the audit

Read-only inspection of the local SQLite database:

| Check | Result |
| --- | --- |
| Assignments 1–4 | USD amounts unchanged |
| Assignment 5 | INR `9500000`, active, unchanged |
| `payments` | 0 |
| `payment_intents` | 0 |
| `ledger_postings` | 0 |
| `webhook_events` | 0 |
| `seller_accounts` | 0 |
| `commission_rules` | 0 |

PHPUnit used SQLite `:memory:`. Additional failure checks used `:memory:` or temporary SQLite files under the user temp directory. The local application database was not written.

Local `.env` has `APP_ENV=local`. It has no `PAYMENT_*` keys, so `PAYMENT_PROVIDER` falls back to `fake` and the webhook secret is empty. An empty secret rejects every webhook. Checkout on the local database stays blocked because no commission rule exists.

## 3. Critical findings

### C1. The fake adapter is bound in production

`config/payments.php` defaults `provider` to `fake`. `.env.example` sets `PAYMENT_PROVIDER=fake`. `AppServiceProvider` binds `FakePaymentGateway` whenever that config value is `fake`. There is no `APP_ENV` check.

```22:28:backend/app/Providers/AppServiceProvider.php
        $this->app->singleton(PaymentGateway::class, function () {
            if (config('payments.provider') !== 'fake') {
                throw new \RuntimeException('Only the simulated payment adapter is available.');
            }

            return new FakePaymentGateway;
        });
```

A production bootstrap of the current code resolved `App\Support\Payments\FakePaymentGateway`. Checkout, confirm, refund, dispute, seller, finance, and webhook routes are registered without an environment guard. A production deploy that keeps the default provider would write `SIMULATED` payment rows into the real database.

Any provider name other than `fake` fails closed. That protects against a missing live adapter. It does not stop the fake adapter from running in production.

### C2. A signed webhook manufactures the capture evidence it later trusts

Phase 7.6 requires the webhook to be a hint and the provider fetch to be the proof. `WebhookService::apply` calls `FakePaymentGateway::simulatePayment` before `PaymentStateService::confirm`. Confirm then fetches that same local record.

```119:129:backend/app/Services/WebhookService.php
        if ($event->event_type === 'payment.captured' && $this->gateway instanceof FakePaymentGateway) {
            $this->gateway->simulatePayment($order, 'captured');
        }

        $actor = User::query()->find($intent->payer_user_id);

        if (! $actor instanceof User) {
            throw new ConflictException('The checkout payer is missing.');
        }

        $this->states->confirm($intent, $actor);
```

An in-memory check opened a checkout, sent a signed `payment.captured` webhook, and did not call `simulatePayment` first. Result: HTTP 200, one new fake payment record, one local payment. The webhook created the provider object that capture treated as confirmation.

`PaymentStateService::confirm` does fetch amount, currency, and the `SIMULATED` label. That fetch is not independent evidence when the webhook writes the fetched row.

## 4. High-risk findings

### H1. Capture does not re-check assignment eligibility

`CheckoutEligibility` checks INR, paise, payer, payee, snapshot match, accepted proposal, cancellation, active seller, and a usable commission rule. `PaymentStateService::confirm` copies the intent snapshot and the fetched amount. It does not call `AssignmentSnapshot::matches`, and it does not reload the live assignment.

An in-memory check opened checkout, changed `assignments.agreed_budget` to `100`, simulated capture, and confirmed. Capture succeeded.

A cancelled assignment, a suspended seller, or a later snapshot mismatch after checkout can still become a captured payment.

### H2. Checkout idempotency is global and incomplete under concurrency

`payment_intents.idempotency_key` is unique across the table. Lookup uses only that key:

```46:52:backend/app/Services/CheckoutService.php
            $existing = PaymentIntent::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing->load('payment');
            }
```

The lookup does not require the same assignment or the same payer. An in-memory check started checkout for assignment A with key `shared-key`, then started checkout for assignment B with the same key. Assignment B received assignment A's intent.

There is no unique constraint for one open intent per assignment. Sequential duplicate checkout with a new key is rejected by an application query. `CheckoutController` always returns HTTP 201, including when an existing intent is replayed.

On SQLite, `lockForUpdate()` compiles to an empty string. Local SQL for a locked assignment read was:

```text
select * from "assignments" where "id" = ?
```

`config/database.php` sets SQLite `busy_timeout` to `null` and `transaction_mode` to `DEFERRED`. PHP 8.3 uses PDO `beginTransaction()`.

Five two-process checkout races on temporary SQLite files each left one open intent. Four losing requests failed with `SQLSTATE[HY000]: General error: 5 database is locked` on the intent insert. One losing request received `This assignment already has an open checkout.` The lock error is an unhandled query exception. On an API request it would surface as HTTP 500, and the client would not receive the existing intent.

A unique constraint violation on the same key is converted to `This checkout was already started.` The existing intent is not returned.

MySQL emits `FOR UPDATE`, so row locks would be stronger there. The missing open-intent uniqueness and the unscoped idempotency key remain on both engines.

### H3. Dispute loss records a refund without a refund or a transfer reversal

`DisputeService::resolve` for `lost` posts a refund ledger entry, sets `refunded_paise` to the full payment amount, and marks the payment `refunded`. It does not create a `refunds` row, call the provider, or reverse the seller transfer.

An in-memory lost dispute left the payment `refunded`, `refunded_paise` equal to `640000`, zero refund rows, and the transfer still `held`.

The payment row, the ledger, and the seller transfer then disagree.

### H4. A disputed payment can still release the seller hold

`TransferService::release` requires a finance administrator, a configured release rule, a held transfer, and a confirmed provider reference. It does not check payment status or seller verification status.

Phase 7.6 requires a held transfer to stay unreleased while the seller is not active. After an in-memory dispute, finance release moved the transfer to `released` while the payment was `disputed`. The test set a temporary release rule in process memory only.

`PayoutService::settle` requires released transfers for one seller and a fetched settlement amount. It does not check that the payment is still captured, and it does not compare the fetched `transfer_references` with the requested transfers.

### H5. Ledger immutability is application-only, and capture posting is not unique

`LedgerService::post` rejects unbalanced, zero, or unknown lines. `LedgerPosting` and `LedgerEntry` block Eloquent update and delete. There is no database trigger. A direct SQL update changed a posting reason in the in-memory check.

`ledger_postings` has no unique key on `payment_id` plus `event_type`. A second `postCapture` for the same payment inserted a second capture posting.

`PaymentStateService::transition` is public. It changes payment status without a row lock and without an authorization check. Callers today are the refund and dispute services. Any later caller can move money status directly.

### H6. Delayed webhook events stay `received` and are not recovered

A delayed event is stored as `received` and left unprocessed until `available_at`. `retryFailed` selects only `status = failed`. After the delay window passed, `retryFailed` returned 0, the event stayed `received`, and no payment was created. No scheduled command calls webhook recovery.

Phase 7.6 requires a `received` event older than the retry window to be picked up by a recovery job.

### H7. Refund idempotency is checked before the payment lock, and the provider is called before the local insert

```31:44:backend/app/Services/RefundService.php
            $existing = Refund::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                return $existing;
            }

            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $remaining = $locked->amount_paise - $locked->refunded_paise;

            if ($amountPaise < 1 || $amountPaise > $remaining) {
                throw new ConflictException('The refund amount is not available.');
            }

            $fetched = $this->gateway->refund($locked->provider_payment_reference, $amountPaise);
```

A sequential second request with the same key returned the first refund and did not call the fake provider again. A two-process same-key refund left one refund row and one fake refund record. The losing process failed with `database is locked` while inserting the fake refund record. `UniqueConstraintViolationException` is not caught. The refund result is trusted without a separate provider fetch.

On MySQL, two requests can both miss the unlocked lookup, both call the provider, and then collide on the unique key.

## 5. Checklist results

| Area | Result | Evidence |
| --- | --- | --- |
| Checkout idempotency and eligibility | Partial | Eligibility checks are present. Sequential duplicate checkout is blocked. Idempotency keys are global. Concurrent SQLite checkout can 500. Capture skips eligibility. |
| Payment status ownership and capture authorization | Partial | Payment row stores money status. Browser `PATCH /payments/{id}/capture` returns 403. Confirm requires the hiring manager or a finance administrator. Confirm does not re-check the assignment. `transition()` is public. |
| Provider evidence validation | Fail | Confirm fetches amount, currency, and label. The webhook writes the fake capture record before that fetch. Refund trusts `refund()` without a fetch. Payout fetches settlement amount and ignores transfer references. |
| Double-entry ledger | Partial | Postings must balance in paise. Eloquent edits are blocked. Direct SQL can change rows. Capture can be posted twice. |
| Rollback and concurrency | Partial | An isolated halfway ledger failure rolled back payment, posting, entries, and transfer, and left the intent `open`. SQLite `lockForUpdate` is a no-op. Concurrent losers can receive `database is locked`. |
| Transfer retries | Pass with gaps | Unknown attempts must be fetched. An unresolved timeout did not create a second attempt. `markNextAttemptTimedOut` is public. Release ignores dispute and seller status. |
| Payout grouping | Partial | One seller, released transfers, and one payout item per transfer are enforced. Payment status and fetched transfer references are not checked. |
| Refund and dispute accounting | Fail | Sequential refund updates status and ledger. Dispute loss marks the payment refunded without a refund row or transfer reversal. |
| Webhook signature and idempotency | Partial | Invalid signature returns 400 and stores no event. Duplicate event id is stored once. Empty secret fails closed. Signed capture webhook creates its own evidence. Stale `received` events are not recovered. |
| Finance administrator authorization | Partial | Platform admin cannot view a payment (403) or Filament payment lists. Finance mutation endpoints reject a platform admin with 409. `FinancePaymentController` has no policy middleware. Seller simulate is reachable by any authenticated user and rejected in the service. |
| Fake adapter isolation | Fail | Fake adapter is the default and is bound in production. |
| Sensitive information | Pass with gaps | Payment show returns id, reference, status, amount, currency, label, and assignment id. Payment services write audit rows, not application logs of secrets. `safePayload` strips only `secret`, `signature`, `bank_account`, and `password`. Seller responses include `provider_account_reference`. |
| SQLite and MySQL | Partial | Money columns are integers. Unique keys exist for intent payment, payment transfer, payout item, and provider event. SQLite ignores `FOR UPDATE`. JSON payload queries and nullable unique seller keys need a MySQL pass. `busy_timeout` is unset. |
| Marketplace regression | Pass for this suite | Existing assignment, commercial, marketplace, media, and verification tests passed with the payment tests. The Vue app still states that acceptance does not collect a payment. |

## 6. Required failure tests

| Case | How it was verified | Result |
| --- | --- | --- |
| Two checkout requests arrive simultaneously | Five two-process races on temporary SQLite files | One intent remained each time. Four losers failed with `database is locked`. One loser received the open-checkout conflict. |
| The same provider event arrives repeatedly | `PaymentFoundationTest::test_duplicate_and_delayed_webhooks_are_idempotent` | One webhook row and one payment. |
| A provider response is delayed | Fake payment `available_at` 120 seconds ahead; delayed webhook in the existing test | Fetch returned null. Confirm was blocked. Delayed webhook stayed `received` until processed after the window. |
| A transfer times out | Existing timeout test and an in-memory repeat | Retry stayed blocked while the fetch was unresolved. Attempt count stayed 1. |
| A ledger posting fails halfway through a transaction | Isolated in-memory confirm with a throw on the second ledger entry | Exception raised. Payments, postings, entries, and transfers were 0. Intent stayed `open`. |
| A refund is requested twice | Sequential same key in memory; two-process same key on a temp SQLite file | Sequential replay returned the same refund. Concurrent loser failed with `database is locked`. Final rows: one refund, `refunded_paise` 20000. |
| An unauthorized administrator accesses finance endpoints | Existing test plus in-memory HTTP calls | Payment read 403. Commission, retry, release, and payout returned 409. |
| The fake adapter is selected in a production environment | Bootstrap with `APP_ENV=production` and `PAYMENT_PROVIDER=fake` | Bound gateway was `FakePaymentGateway`. |
| A webhook contains an invalid signature | Existing test and in-memory repeat | HTTP 400. No event stored. |

## 7. Tests executed

`php artisan test` from `backend/`:

```text
Tests:    67 passed (517 assertions)
Duration: 20.42s
```

`PaymentFoundationTest` contributed 11 passing tests. The suite covers seller records, USD and snapshot rejection, sequential duplicate checkout, fake success and failure, timeout retry, duplicate and delayed webhooks, invalid signature, balanced ledger postings, Eloquent immutability, one partial refund, a won dispute, platform-admin denial, grouped payout, and checkout blocked without a commission rate.

Additional audit checks ran outside the committed suite, on in-memory or temporary SQLite databases. They are listed in section 6.

Frontend typecheck and build were not re-run. This audit did not change the Vue application.

## 8. Missing test coverage

The committed suite does not cover:

- two checkout requests at the same time
- the same checkout idempotency key on two assignments
- capture after the assignment snapshot changes
- a signed capture webhook with no prior simulated payment
- recovery of a `received` webhook after `available_at`
- ledger failure halfway through confirm, in the committed suite
- refund requested twice, sequential or concurrent
- dispute loss against refund rows and transfer status
- hold release or payout while a payment is disputed
- seller suspension after capture
- fake adapter binding when `APP_ENV=production`
- finance authorization returning 403
- duplicate capture ledger posting
- direct SQL mutation of ledger rows
- MySQL execution of the payment suite
- payout fetch whose transfer references do not match

## 9. What the current foundation does correctly

- Checkout uses `assignments.agreed_budget`, not the project budget.
- USD assignments, snapshot mismatches, inactive sellers, and a missing commission rate are rejected at checkout.
- New payment rows are labeled `SIMULATED` and stored in INR paise.
- The browser cannot mark a payment captured.
- A platform administrator is not a finance administrator.
- Filament payment and ledger resources are list-only and finance-gated.
- An empty webhook secret rejects every signature.
- HMAC comparison uses `hash_equals`.
- Transfer retry requires a fetch of an unknown attempt.
- Hold release stays blocked while `PAYMENT_RELEASE_RULE` is empty.
- Gateway fee posting stays blocked until a fee bearer is supplied.
- No commission rate is seeded. Local commission rules remain empty.
- Historical assignment amounts and currencies were unchanged.

## 10. Recommended fixes, in priority order

1. Refuse to bind `FakePaymentGateway` when `APP_ENV=production`. Keep checkout and webhook routes closed until a live adapter exists. Default production `PAYMENT_PROVIDER` away from `fake`.
2. Stop creating provider capture records inside webhook processing. Verify the signature, store the event, fetch the provider object, then capture only when the fetch matches.
3. Re-run checkout eligibility, including snapshot match, seller status, and assignment status, inside capture.
4. Scope checkout idempotency to the assignment and the payer. Return the existing intent on a replay or a unique-key collision. Add a database rule that allows only one open intent per assignment.
5. Make SQLite concurrency fail closed with a controlled conflict, or require MySQL before any shared deployment. Set a busy timeout. Do not treat `lockForUpdate` as a SQLite lock.
6. On dispute loss, create a refund record, confirm the provider refund, reverse the seller transfer, and keep payment, ledger, and transfer in agreement.
7. Block hold release and payout while the payment is disputed or refunded, and while the seller is not active. Compare fetched settlement transfer references with the payout items.
8. Lock and re-check refund idempotency before calling the provider. Catch a unique-key collision and return the existing refund. Fetch the provider refund before posting the ledger.
9. Recover stale `received` webhook events. Add a scheduled recovery command.
10. Enforce ledger immutability in the database. Make capture posting unique per payment. Keep `PaymentStateService::transition` private to authorized services and lock the payment row.
11. Return 403 for finance authorization failures. Put finance middleware on the finance routes.
12. Add the missing tests in section 8, including a MySQL run, before any live adapter work.

## 11. Real payment integration

Real payment integration is not safe to begin.

A live adapter would inherit the current capture, webhook, refund, dispute, release, and production-binding behavior. Commission rate, fee bearer, and release rule are still unset. No Razorpay or Cashfree adapter exists. Gateway approval is not claimed.

Real payment capture remains **NO-GO**.
