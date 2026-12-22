# Phase 7.11 — Independent Financial Security Re-Audit

Date: 21 December 2026

Independent re-audit of the Phase 7.10 remediation. Application code, migrations, and existing database records were not changed. No gateway was configured. No credential was added. No real transaction was processed. `migrate:fresh` was not run on the local database.

Documents read:

- `PHASE_7_1_REPORT.md`
- `PHASE_7_2_PAYMENT_ARCHITECTURE.md`
- `PHASE_7_3_PAYMENT_READINESS.md`
- `PHASE_7_4_PAYMENT_FOUNDATION.md`
- `PHASE_7_5_FOUNDATION_REVIEW.md`
- `PHASE_7_6_PAYMENT_ARCHITECTURE_RECONCILIATION.md`
- `PHASE_7_7_ASSIGNMENT_AUTHORIZATION_HARDENING.md`
- `PHASE_7_8_PAYMENT_FOUNDATION_IMPLEMENTATION.md`
- `PHASE_7_9_FINANCIAL_FOUNDATION_AUDIT.md`
- `PHASE_7_10_FINANCIAL_SECURITY_REMEDIATION.md`

Implementation inspected: Laravel payment services, adapter guard, webhook handler, checkout, capture, refund, dispute, transfer release, payout, ledger, policies, Filament payment resource, finance routes, `config/payments.php`, `config/database.php`, `AppServiceProvider`, `bootstrap/app.php`, the Phase 7.10 constraint migration, and the payment tests.

## 1. Decision

**NO-GO.**

Phase 7.10 genuinely closed the Phase 7.9 critical findings and most of the original high-risk findings. Production cannot boot with the fake adapter. A signed webhook can no longer manufacture capture evidence. Capture re-checks the live assignment. Checkout idempotency is scoped for the same payer. A lost dispute no longer invents a refund.

Two new high-risk financial-integrity defects remain on the dispute and refund path that Phase 7.10 introduced:

1. A refund after a lost dispute posts against `gateway_clearing` after those funds have already moved to `dispute_clearing`. The posting still balances, but `gateway_clearing` becomes negative and `dispute_clearing` stays open.
2. A refund while a dispute is still open can mark the payment `refunded` and leave the dispute `open`. A later finance outcome then fails because the payment is no longer `disputed`.

Phase 7.6 requires a lost dispute to post the refund and clear `dispute_clearing`. The current refund path does not do that after a recorded loss.

Real payment integration remains **NO-GO**. Real payment capture remains **NO-GO**.

## 2. Local database after the audit

Read-only inspection of the local SQLite database:

| Check | Result |
| --- | --- |
| Assignments 1–4 | USD amounts unchanged |
| Assignment 5 | INR `9500000`, active, unchanged |
| `payments` | 0 |
| `payment_intents` | 0 |
| `ledger_postings` | 0 |
| `ledger_entries` | 0 |
| `webhook_events` | 0 |
| `seller_accounts` | 0 |
| `commission_rules` | 0 |
| `refunds` | 0 |
| `disputes` | 0 |
| `seller_transfers` | 0 |
| Ledger triggers | 4 present |
| Phase 7.10 unique indexes | present |

PHPUnit used SQLite `:memory:`. Additional checks used `:memory:` or temporary SQLite files under the user temp directory. The local application database was not written.

Local `.env` has `APP_ENV=local` and `PAYMENT_PROVIDER=fake`. The webhook secret, fee bearer, and release rule are empty. Local checkout stays blocked because no commission rule exists.

## 3. Phase 7.9 findings, Phase 7.10 fixes, and independent verification

### C1. Fake adapter isolation

**Original Phase 7.9 finding.** The fake adapter was the default in every environment, including production. A production bootstrap resolved `FakePaymentGateway`.

**Phase 7.10 fix.** `PAYMENT_PROVIDER` has no default. Fake is allowed only in `local` or `testing`. Production boot throws if the provider is `fake`. Payment operations also fail closed.

**Independent verification.** Isolated process boots, with `DB_DATABASE=:memory:` so the local database was not opened for writes:

| Environment | Provider | Boot | Gateway resolve |
| --- | --- | --- | --- |
| `production` | `fake` | Failed: `The simulated payment adapter cannot run in production.` | Not reached |
| `production` | empty | Booted | `A payment provider must be configured explicitly.` |
| `production` | `razorpay` | Booted | `No live payment adapter is configured.` |
| `staging` | `fake` | Booted | `The simulated payment adapter requires an explicit local or testing environment.` |
| `local` | `fake` | Booted | `FakePaymentGateway` |
| `testing` | `fake` | Booted | `FakePaymentGateway` |

`AppServiceProvider::boot` refuses production plus `fake`. `PaymentAdapterGuard` refuses fake outside `local` and `testing`, refuses an empty provider, and refuses every non-fake name because no live adapter exists. `AppServiceProvider` still constructs `FakePaymentGateway` after the guard, so the only way to obtain a gateway object is to pass that guard.

PHPUnit forces `APP_ENV=testing` and `PAYMENT_PROVIDER=fake`. `test_production_rejects_the_fake_adapter` mutates the already-booted testing app. That test proves the guard and the HTTP 503 path. It does not prove production boot failure. The isolated production boot above does.

No alternate configuration path activated the fake adapter in production. Staging plus `fake` can boot, and every payment operation still fails closed.

**Status.** Resolved.  
**Residual risk.** Low. `.env.example` still sets `PAYMENT_PROVIDER=fake` for local use. A production copy of that file would fail boot, which is fail-closed.

### C2. Capture verification

**Original Phase 7.9 finding.** `WebhookService::apply` called `FakePaymentGateway::simulatePayment` before confirm. The webhook wrote the provider record that capture later fetched.

**Phase 7.10 fix.** Webhook processing fetches the provider object and captures only when that fetch exists. A signed webhook with no prior simulated payment fails.

**Independent verification.**

- Current `WebhookService::apply` contains no `simulatePayment` call. It fetches `fetchPaymentForOrder` and fails when the fetch is null.
- An isolated signed `payment.captured` webhook, with no prior simulated payment, returned HTTP 200 with event status `failed`, created 0 payments, and created 0 fake payment records.
- `PaymentStateService::confirm` fetches the provider payment, requires `SIMULATED`, requires gateway name `fake`, and matches amount and INR.
- Browser `POST /api/v1/payment-intents/{id}/confirm` with no provider payment returned 409 and created 0 payments.
- Browser `PATCH /api/v1/payments/{id}/capture` returned 403. The payment stayed `captured` only because a prior service confirm had already recorded it from a provider fetch.
- Two later capture webhooks with different event ids left 1 payment and 1 capture posting.

`FakePaymentGateway::simulatePayment` remains a public test helper. Application webhook code no longer calls it.

**Status.** Resolved.  
**Residual risk.** Low. The public simulate helper is acceptable only while the fake adapter cannot bind outside local and testing.

### H1. Capture eligibility and assignment snapshot

**Original Phase 7.9 finding.** Confirm copied the intent snapshot and did not reload the live assignment.

**Phase 7.10 fix.** Confirm reloads the assignment and re-runs checkout eligibility, including snapshot match, INR, seller status, and cancellation.

**Independent verification.**

- After checkout, `assignments.agreed_budget` was changed to `100` by direct SQL in `:memory:`. Confirm threw a snapshot conflict and created 0 payments.
- Capture after seller suspension created 0 payments.
- Capture after assignment cancellation created 0 payments.
- `assertCaptureEligibility` also requires the live assignment amount, payer, and payee to match the intent.

The committed test `test_capture_rejects_a_changed_snapshot` passed in the full suite.

**Status.** Resolved.

### H2. Checkout idempotency and concurrency

**Original Phase 7.9 finding.** Idempotency keys were global. Concurrent SQLite checkout could return an unhandled lock error. A unique-key collision did not return the existing intent.

**Phase 7.10 fix.** Keys are unique per payer, assignment, and key. One open intent per assignment is enforced by a generated unique key. SQLite busy timeout is 5000 ms. A locked database returns HTTP 409 with `retryable: true`.

**Independent verification.**

- The same payer replaying the same key received the same intent.
- HTTP duplicate checkout returned 201/201 with the same intent id.
- The same key string on two assignments created two intents.
- `test_concurrent_checkout_creates_only_one_open_intent` passed. Two processes left one open intent.
- `test_a_locked_database_returns_a_retryable_response` passed. The renderer maps lock and deadlock messages to HTTP 409.
- Local and in-memory SQLite SQL for a locked assignment read remained `select * from "assignments" where "assignments"."id" = ? limit 1`. `lockForUpdate()` is still a no-op on SQLite.
- Unique indexes `payment_intents_payer_assignment_key_unique` and `payment_intents_one_open_assignment` are present on the local database.

SQLite and MySQL behavior is documented in `PHASE_7_10_FINANCIAL_SECURITY_REMEDIATION.md`: SQLite ignores `FOR UPDATE` and relies on unique constraints, transactions, and the busy timeout; MySQL emits `FOR UPDATE` and uses the same unique constraints. `backend/README.md` documents fake-adapter isolation. It does not separately describe the SQLite and MySQL lock difference.

**New related finding.** Checkout stores `payer_user_id` from the assignment, which is the project owner. Replay lookup uses the acting user's id. An isolated hiring-organization manager opened checkout, then replayed the same key. The replay threw `This assignment already has an open checkout.` One intent remained. Duplicate charging is still blocked. The replay is not consistent for a manager who is not the stored payer.

**Status.** Original H2 resolved for the same payer.  
**Residual risk.** Medium for organization-manager replay. Medium for SQLite lock behavior and the unexecuted MySQL suite.

### H3. Disputes and refunds

**Original Phase 7.9 finding.** A lost dispute marked the payment refunded, set `refunded_paise`, posted a refund ledger line, and left no refund row and no transfer reversal.

**Phase 7.10 fix.** A lost dispute records the outcome only. The payment stays `disputed`. A later refund is a separate `RefundService` operation. Refund locks the payment, fetches the provider refund, and scopes idempotency to the payment.

**Independent verification of the original defect.**

- After an isolated lost dispute, the payment stayed `disputed`, `refunded_paise` stayed 0, and no refund posting was created. The committed test `test_a_lost_dispute_does_not_refund_the_payment` passed.
- A normal partial refund created one refund row, one transfer reversal, and a balanced ledger: `gateway_clearing` 620000 after a 20000 refund of 640000.
- Sequential refund replay with the same key is covered by `test_a_refund_is_a_separate_operation_and_is_idempotent`.

**Independent verification of the replacement path.** See new findings N1 and N2. The original automatic-refund defect is gone. The later authorized refund does not keep the ledger and the dispute record in agreement.

**Status.** Original H3 resolved. Replacement path is not financially complete.

### H4. Hold release

**Original Phase 7.9 finding.** Finance release ignored payment status, dispute status, and seller verification. A disputed payment could release the seller hold.

**Phase 7.10 fix.** Release requires a finance administrator, a configured release rule, a held transfer, a captured or partially refunded payment, no open dispute, a non-cancelled assignment, and an active seller. A blocked release writes `release_blocked`.

**Independent verification.**

- Platform admin release returned 409. Seller release returned 409. The transfer stayed `held`.
- An open dispute blocked release.
- A lost dispute left the payment `disputed` and blocked release.
- A failed transfer blocked release.
- A suspended seller blocked release.
- A full refund reversed the transfer. Later release was blocked.
- A blocked release wrote `release_blocked`.
- Payout still rejects disputed or refunded payments, open disputes, and mismatched fetched transfer references.

Hold release stays blocked on the local database because `PAYMENT_RELEASE_RULE` is empty.

**Status.** Resolved.  
**Residual risk.** Medium. Finance authorization failures still return 409 rather than 403.

### H5. Ledger immutability, unique capture, and status transitions

**Original Phase 7.9 finding.** Ledger immutability was application-only. Capture posting was not unique. `transition()` changed status without a lock.

**Phase 7.10 fix.** SQLite and MySQL triggers reject ledger update and delete. Capture posting is unique per payment. `transition()` locks the payment row.

**Independent verification.**

- Eloquent guards remain on `LedgerPosting` and `LedgerEntry`.
- Direct SQL update of a posting is rejected by `test_duplicate_capture_postings_and_direct_ledger_updates_are_rejected`.
- Direct SQL insert of a second capture posting was rejected in an isolated check. One capture posting remained.
- Capture lines balanced at 640000 / 640000.
- A halfway ledger failure during confirm rolled back payment, posting, and entries. The intent stayed `open`.
- Four ledger triggers are present on the local SQLite database.

`PaymentStateService::transition` is still public. It now locks the payment and rejects illegal transitions. Callers today are refund and dispute. A later caller can still move money status without a separate authorization check.

**Status.** Original H5 resolved for immutability and duplicate capture.  
**Residual risk.** Medium. Public `transition()` remains.

### H6. Stale received webhooks

**Original Phase 7.9 finding.** Delayed events stayed `received`. `retryFailed` selected only `failed`. No scheduled recovery existed.

**Phase 7.10 fix.** `retryFailed` recovers failed events and received events whose `available_at` has passed. `payments:recover-webhooks` is scheduled every minute.

**Independent verification.** Current `WebhookService::retryFailed` selects both states. `routes/console.php` registers the command and the schedule. `test_stale_received_webhooks_are_recovered_after_the_delay` passed.

**Status.** Resolved.

### H7. Refund idempotency and provider fetch

**Original Phase 7.9 finding.** Refund idempotency was checked before the payment lock. The provider refund was trusted without a fetch. A unique-key collision was uncaught.

**Phase 7.10 fix.** Refund locks first, looks up the scoped key, fetches the provider refund, and returns the existing refund on collision.

**Independent verification.** Current `RefundService::simulate` locks the payment, looks up `(payment_id, idempotency_key)`, calls `refund`, then `fetchRefund`, and catches `UniqueConstraintViolationException`. The committed sequential idempotency test passed. Unique index `refunds_payment_key_unique` is present locally.

**Status.** Resolved for the original race and fetch gap.  
**Residual risk.** The refund posting itself is wrong after a lost dispute. See N1.

## 4. New vulnerabilities

### N1. Refund after a lost dispute unbalances the clearing accounts

**Risk.** High.

Phase 7.10 records a lost dispute and leaves the hold in `dispute_clearing`. `RefundService` posts `dispute_won` only when an open dispute still exists. After a loss, the dispute is `resolved`, so that reverse posting is skipped. The refund then credits `gateway_clearing` even though the dispute hold already moved those funds out of `gateway_clearing`.

Isolated in-memory result for one 640000 payment, commission 1000 bps:

| Stage | `gateway_clearing` | `dispute_clearing` | `seller_payable` | `platform_commission` | Debit | Credit |
| --- | --- | --- | --- | --- | --- | --- |
| After lost dispute | 0 | 640000 | -576000 | -64000 | 1280000 | 1280000 |
| After later full refund | -640000 | 640000 | 0 | 0 | 1920000 | 1920000 |

The payment became `refunded`. One refund row and one transfer reversal were created. Global debit still equalled credit. The provider-clearing account went negative, and the dispute withhold remained.

Phase 7.6 section 6.6 requires a lost dispute to post the refund against remaining commission and seller payable and to clear `dispute_clearing`. The current lost-then-refund path does neither correctly.

This path is reachable: `RefundService` allows a refund while the payment is `disputed`.

### N2. Refund during an open dispute can leave the dispute unresolved

**Risk.** High.

An isolated full refund while the dispute was still open posted `dispute_won` and then the refund. The ledger cleared: `gateway_clearing` 0, `dispute_clearing` 0, seller and commission 0. The payment became `refunded`. The dispute stayed `open`.

A later finance `won` outcome failed with `That payment status change is not allowed.` The dispute remained `open`. Release stays blocked because the payment is refunded, so seller funds are not released. The dispute record and the payment record still disagree, and finance cannot close the dispute through `DisputeService::resolve`.

### N3. Organization-manager checkout replay does not return the existing intent

**Risk.** Medium.

A hiring-organization manager can start checkout. The intent stores the project owner's user id as payer. Replay lookup uses the manager's user id. The isolated replay threw `This assignment already has an open checkout.` One intent remained. The unique open-intent rule prevents a second charge. The client does not receive the existing intent.

## 5. Financial integrity checklist

| Area | Result | Evidence |
| --- | --- | --- |
| Ledger immutability | Pass | Eloquent guards, SQLite triggers, direct SQL update rejected, local triggers present |
| Balanced debit and credit | Pass with a new defect | Capture, won dispute, open-dispute refund, and partial refund balanced. Lost-then-refund still summed to zero while `gateway_clearing` went negative |
| Duplicate event protection | Pass | Duplicate webhook event id stored once. Two capture event ids left one payment and one capture posting |
| Transaction rollback | Pass | Halfway ledger failure left 0 payments, 0 postings, 0 entries, intent `open` |
| Payment state transitions | Partial | Illegal transitions are rejected. Public `transition()` remains. Refund can move a disputed payment to refunded while the dispute stays open |
| Transfer state transitions | Pass for release gates | Held required. Failed, reversed, disputed, refunded, and suspended-seller releases blocked |
| Finance administrator permissions | Partial | Finance can read payments. Platform admin cannot. Filament payment list is finance-only and cannot create, edit, or delete. Finance denials still return 409 |
| Fake adapter isolation | Pass | Production fake boot fails. Staging fake operations fail closed. Empty and unknown providers fail closed |
| Capture proof | Pass | Webhook cannot forge evidence. Confirm requires a provider fetch and a live snapshot check |
| Browser status changes | Pass | Confirm without provider evidence returned 409. Capture patch returned 403 |

## 6. Tests actually executed

Full backend suite, from `backend/`:

```text
php artisan test
Tests:    82 passed (579 assertions)
Duration: 14.59s
```

`PaymentFoundationTest`: 11 passed.  
`PaymentSecurityRemediationTest`: 15 passed.

Frontend:

```text
npx vue-tsc --noEmit
exit 0

npm run build
succeeded
```

Independent checks outside the committed suite, on SQLite `:memory:` or isolated boot processes:

| Check | Result |
| --- | --- |
| Production boot with `PAYMENT_PROVIDER=fake` | Failed closed |
| Production boot with empty provider | Booted; gateway resolve failed closed |
| Production boot with `razorpay` | Booted; no live adapter |
| Staging boot with `fake` | Booted; gateway resolve failed closed |
| Local and testing boot with `fake` | Fake adapter resolved |
| Signed webhook with no provider payment | Event failed; 0 payments; 0 fake payment records |
| Two capture event ids after confirm | 1 payment; 1 capture posting |
| Snapshot change before capture | Capture blocked |
| Seller suspension before capture | Capture blocked |
| Assignment cancellation before capture | Capture blocked |
| Browser confirm with no provider payment | HTTP 409; 0 payments |
| Browser capture patch | HTTP 403 |
| Halfway ledger failure | Full rollback; intent stayed `open` |
| Same-payer checkout replay | Same intent |
| HTTP duplicate checkout | 201/201; same intent id |
| Shared key on two assignments | Two intents |
| Lost dispute then full refund | Payment refunded; `gateway_clearing` -640000; `dispute_clearing` 640000 |
| Open dispute then full refund | Ledger cleared; dispute stayed `open` |
| Won outcome after that refund | Failed; dispute stayed `open` |
| Won dispute | `gateway_clearing` restored; payment `captured` |
| Partial refund | Balanced; one refund; one reversal |
| Unauthorized release | Admin 409; seller 409; transfer `held` |
| Open and lost dispute release | Blocked; `release_blocked` audited |
| Failed transfer and suspended seller release | Blocked |
| Refunded payment release | Blocked; transfer `reversed` |
| Organization-manager checkout replay | Open-checkout conflict; 1 intent |
| Direct SQL second capture posting | Rejected |
| SQLite lock SQL | No `FOR UPDATE` |
| Local SQLite read | Assignments unchanged; financial tables empty |

The concurrent checkout test used a temporary SQLite file and deleted it afterward.

## 7. Remaining limitations

- No live gateway adapter exists. Production payment operations stay unavailable.
- Commission rate, fee bearer, and release rule are still unset. Local checkout stays blocked. Hold release stays blocked.
- Finance authorization failures still return HTTP 409 rather than 403.
- `PaymentStateService::transition` remains public.
- SQLite `lockForUpdate()` remains a no-op. Unique constraints, transactions, and the busy timeout reduce duplicate risk. A concurrent loser can still receive a retryable lock response.
- The payment suite has not been executed against MySQL.
- `backend/README.md` does not separately document SQLite versus MySQL lock behavior. The Phase 7.10 report does.
- A lost dispute leaves the payment `disputed` until a separate refund is recorded. That later refund currently mis-posts the ledger.
- A refund during an open dispute does not close the dispute.
- Organization-manager checkout replay does not return the existing intent.
- `.env.example` still sets `PAYMENT_PROVIDER=fake` for local development.
- Real capture, real payouts, and production webhook secrets remain out of scope.

## 8. Risk classification

| ID | Item | Class | Status |
| --- | --- | --- | --- |
| C1 | Fake adapter in production | Critical | Resolved |
| C2 | Webhook manufactured capture evidence | Critical | Resolved |
| H1 | Capture skipped assignment eligibility | High | Resolved |
| H2 | Global checkout idempotency and lock failures | High | Original defect resolved |
| H3 | Lost dispute invented a refund | High | Original defect resolved |
| H4 | Disputed hold release | High | Resolved |
| H5 | Ledger mutability and duplicate capture | High | Resolved |
| H6 | Stale received webhooks | High | Resolved |
| H7 | Refund idempotency before lock, no fetch | High | Resolved |
| N1 | Refund after lost dispute mis-posts clearing accounts | High | Open |
| N2 | Refund during open dispute leaves dispute unresolved | High | Open |
| N3 | Organization-manager checkout replay | Medium | Open |
| R1 | Finance denials return 409 | Medium | Open |
| R2 | Public `transition()` | Medium | Open |
| R3 | SQLite `lockForUpdate` no-op; MySQL suite not run | Medium | Open |
| R4 | README omits SQLite versus MySQL lock note | Low | Open |
| R5 | `.env.example` still defaults local fake provider | Low | Open |
| R6 | Checkout replay still returns HTTP 201 | Low | Open |

No remaining critical finding from Phase 7.9 is open. Two new high-risk findings are open.

## 9. Required next work

1. On a lost dispute, either keep the dispute withhold until refund and post the refund against `dispute_clearing`, or reverse the withhold and then refund `gateway_clearing`. After a full lost-dispute refund, `gateway_clearing` and `dispute_clearing` must both be zero.
2. When a refund is recorded against an open dispute, close or otherwise reconcile that dispute so a later outcome cannot fail on payment status.
3. Scope checkout replay lookup to the stored assignment payer, or store the acting manager in a way that replay can find the same intent.
4. Add committed tests for lost-then-refund ledger accounts, refund-during-open-dispute resolution, and organization-manager replay.
5. Return 403 for finance authorization failures. Keep `transition()` inside authorized services.
6. Run the payment suite against MySQL before any shared deployment.
7. Document SQLite and MySQL lock behavior in `backend/README.md`.

## 10. Real payment integration

Real payment integration is not safe to begin.

The capture, webhook, production-binding, and hold-release defects from Phase 7.9 are closed in the simulated foundation. A live adapter would still inherit the lost-dispute refund posting, the unresolved dispute after refund, unset commission and release policy, and the absence of a live adapter.

**NO-GO** for treating Phase 7.10 as a completed security remediation.  
**NO-GO** for real payment integration.  
Real payment capture remains **NO-GO**.
