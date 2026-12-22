# Phases 7.14–7.19 — Master Financial Completion Plan

Date: 21 December 2026

This document is the single record for Stages A–F. It covers transfer-reversal remediation, an independent security re-audit, gateway readiness, sandbox status, isolated financial testing, and production readiness.

No Razorpay or Cashfree credential was added. No real payment, refund, transfer, or payout was processed. `migrate:fresh` was not run on the local database. Historical assignments were not rewritten. The Vue frontend was not changed.

Documents read:

- `PHASE_7_6_PAYMENT_ARCHITECTURE_RECONCILIATION.md`
- `PHASE_7_8_PAYMENT_FOUNDATION_IMPLEMENTATION.md`
- `PHASE_7_9_FINANCIAL_FOUNDATION_AUDIT.md`
- `PHASE_7_10_FINANCIAL_SECURITY_REMEDIATION.md`
- `PHASE_7_11_FINANCIAL_SECURITY_RE_AUDIT.md`
- `PHASE_7_12_DISPUTE_REFUND_RECONCILIATION.md`
- `PHASE_7_13_DISPUTE_REFUND_SECURITY_AUDIT.md`

Implementation inspected: refund, dispute, ledger, checkout, capture, transfer, payout, webhook, adapter guard, payment controllers, policies, Filament finance resources, payment migrations, and the payment tests.

All simulated amounts below use 640000 paise. The hypothetical PHPUnit commission is 1000 basis points. That rate is not a RebbaStudio commission rate. Ledger balances use debit minus credit.

## 1. Final decision

**NO-GO** for real payment capture.  
**NO-GO** for production launch.  
**NO-GO** for gateway sandbox integration.

Stage A closed the Phase 7.13 high-risk transfer-reversal defect. Independent Stage B checks confirmed that later refunds now create their own reversal rows and that payment, ledger, and transfer records agree. That simulated integrity work is verified.

The later pre-sandbox technical review in section 14 rechecked the remaining medium findings on isolated SQLite databases. SQLite concurrency did not overspend a payment or transfer. MySQL row locking was not verified, because no configured MySQL test database or credentials were available. Remaining medium findings are still open.

Gateway integration remains **BLOCKED**. No written provider approval, sandbox credential, commission rate, fee bearer, or release rule exists. Legal pages still state that they are not counsel-reviewed. Local runtime is still SQLite, debug-enabled, and mail-to-log.

Real payment capture remains disabled.

## 2. Original Phase 7.13 defects

| ID | Finding | Class | Status after this plan |
| --- | --- | --- | --- |
| H1 | After the first partial refund the transfer became `partially_reversed`. Later refunds skipped reversal processing. After refunds of 20000, 20000, and 600000 the payment was `refunded` and `seller_payable` was 0, while the transfer stayed `partially_reversed` at 558000 with one reversal. | High | Resolved |
| M1 | SQLite concurrent losers can receive `database is locked`. HTTP maps that to retryable 409. | Medium | Open. Rechecked in section 14 |
| M2 | SQLite `lockForUpdate()` is a no-op. The suite was not run against MySQL. | Medium | Open. Rechecked in section 14 |
| M3 | Finance authorization failures still return 409. | Medium | Open. Rechecked in section 14 |
| M4 | `PaymentStateService::transition` remains public. | Medium | Open. Rechecked in section 14 |
| M5 | Refund posting uniqueness is application-only. | Medium | Open. Rechecked in section 14 |
| L1 | `LedgerService::reverse` is unused and would desynchronize payment status if called. | Low | Open |
| L2 | Delayed provider dispute events are not implemented. | Low | Open |

Phase 7.12 clearing-account and `refund_settled` rules were kept.

## 3. Stage A — Transfer reversal reconciliation

### 3.1 Implementation decisions

1. Remaining reversible value is `original_amount_paise` minus the sum of `transfer_reversals.amount_paise`. Transfer status alone no longer decides whether a refund may reverse.
2. Every eligible refund creates one reversal row keyed to that refund. `transfer_reversals.refund_id` is unique.
3. Eligible transfer states are `held`, `released`, and `partially_reversed`.
4. After each reversal the transfer amount is set to the remaining reversible value. Status becomes `partially_reversed`, or `reversed` when remaining value is 0.
5. A fully reversed transfer has remaining reversible amount 0 and cannot be paid out.
6. A released transfer that is later partially refunded keeps `released_at`. Payout may settle only the remaining amount.
7. A held transfer that is partially refunded may still be released for the remaining amount. Payout still requires a prior release.
8. Refund and payout both lock the payment, then the transfer. A paid-out transfer cannot be refunded. Concurrent refund and payout cannot both succeed.
9. Refunded paise is reserved with a conditional update so two refunds cannot exceed the payment amount.
10. Refund, ledger, and reversal writes stay in one database transaction. A forced reversal insert failure rolls the refund back.

### 3.2 Files changed

- `backend/app/Services/RefundService.php`
- `backend/app/Services/PayoutService.php`
- `backend/app/Services/TransferService.php`
- `backend/app/Models/SellerTransfer.php`
- `backend/app/Models/TransferReversal.php`
- `backend/app/Models/Refund.php`
- `backend/database/migrations/2026_12_21_200000_reconcile_transfer_reversal_amounts.php`
- `backend/tests/Feature/PaymentTransferReversalReconciliationTest.php`
- `backend/tests/Feature/PaymentFinancialMatrixTest.php`
- `backend/tests/Support/concurrent_financial_prepare.php`
- `backend/tests/Support/concurrent_refund_worker.php`
- `backend/tests/Support/concurrent_payout_worker.php`
- `docs/PHASE_7_14_TO_7_19_MASTER_FINANCIAL_COMPLETION_PLAN.md`

### 3.3 Migration added

`2026_12_21_200000_reconcile_transfer_reversal_amounts.php`

- Adds `seller_transfers.original_amount_paise`
- Adds `seller_transfers.released_at`
- Adds unique index `transfer_reversals_refund_id_unique`
- Backfills original amount from the current transfer amount plus existing reversals, and from the payment seller payable
- Backfills `released_at` from a `released` audit row, or from a currently `released` transfer

The migration was applied to the local SQLite database with `php artisan migrate --force`. It did not create payment rows.

### 3.4 Mandatory scenario

Original transfer: 576000 seller paise from a 640000 payment.

| Stage | Payment | Ledger seller payable | Transfer | Reversals |
| --- | --- | --- | --- | --- |
| After 20000 | `partially_refunded`, 20000 | 558000 credit | `partially_reversed`, 558000 | 1 |
| After second 20000 | `partially_refunded`, 40000 | 540000 credit | `partially_reversed`, 540000 | 2 |
| After 600000 | `refunded`, 640000 | 0 | `reversed`, 0 | 3 |

Independent result: three unique reversal records, remaining reversible amount 0, debit 1280000, credit 1280000, `gateway_clearing` 0, `platform_commission` 0. No negative clearing balance.

### 3.5 Stage A tests

`PaymentTransferReversalReconciliationTest`: 10 passed.

Covered:

- multiple partial refunds then a full refund
- released-transfer partial refunds and remaining payout amount
- held partial refund, later release, remaining payout
- full refund excludes payout
- duplicate refund key does not create a second reversal
- distinct refund keys each create a reversal
- forced reversal failure rolls back refund, ledger, and transfer
- paid-out transfer cannot be refunded
- concurrent partial refunds do not overspend
- concurrent refund and payout do not both succeed

## 4. Stage B — Independent financial security re-audit

Stage B did not rely only on the new PHPUnit tests. Isolated SQLite `:memory:` and temporary SQLite files were used. Application services were called directly. The committed suite was then re-run.

### 4.1 Independent ledger and dispute results

| Scenario | Expected | Actual | Result |
| --- | --- | --- | --- |
| Three refunds 20000 / 20000 / 600000 | 3 reversals, transfer `reversed` 0, seller 0 | Matched | Pass |
| Full refund after lost dispute | clearing accounts 0, dispute stays `lost`, no `dispute_won` | Matched | Pass |
| Partial refund during open dispute | dispute stays `open`, payment `disputed`, `dispute_clearing` 620000 | Matched | Pass |
| Second partial refund during open dispute | 2 reversals, transfer 540000, dispute still `open` | Matched | Pass |
| Full refund after those partials | dispute `refund_settled`, all clearing and payable accounts 0 | Matched | Pass |
| Refund after won dispute | `gateway_clearing` restored to 640000, then refund clears accounts | Matched | Pass |
| Duplicate refund key | same refund, 1 reversal | Matched | Pass |
| Later finance `won` after full refund | outcome stays `refund_settled` | Matched | Pass |
| Released partial refund then payout | payout 558000, seller payable 0 | Matched | Pass |
| Seller refund / admin payout | denied | Matched | Pass |
| Ledger update or delete | rejected; correction creates a new posting | Matched | Pass |
| Production boot with `PAYMENT_PROVIDER=fake` | failed closed | `The simulated payment adapter cannot run in production.` | Pass |

### 4.2 Independent concurrency results

Each race used a temporary SQLite file that was deleted afterward.

| Race | Observed loser | Final state |
| --- | --- | --- |
| Same-key full refunds | `database is locked` | 1 refund, 1 reversal, payment `refunded`, transfer `reversed` 0, ledger balanced |
| Two 400000 refunds | `database is locked` | 1 refund of 400000, 1 reversal of 360000, transfer 216000, refunded paise 400000 |
| Full refund and payout | refund `database is locked` | payout 576000, 0 refunds, payment `captured`, transfer `released` |

These races did not create two refunds, two reversals for one refund, or a refund plus a payout on the same transfer. A concurrent loser can still receive a raw SQLite lock error. An API request maps that error to HTTP 409 with `retryable: true`.

### 4.3 Previous protections rechecked

| Control | Result |
| --- | --- |
| Checkout authorization | Unauthorized seller and stranger checkout remain 409 |
| Hiring-organization manager replay | Existing test still returns one intent |
| Assignment snapshot validation | Capture still rejects a changed snapshot and a USD assignment |
| Independent provider capture verification | Confirm still requires a provider fetch; browser capture remains 403 |
| Webhook authenticity | Invalid signature returns 400 and stores no event |
| Webhook replay | Existing duplicate and delayed webhook tests still pass |
| Refund idempotency | Same key returns the same refund and one reversal |
| Dispute/refund interaction | Open, lost, won, and `refund_settled` rules still hold |
| Transfer reversals | Cumulative reversals now match refunds |
| Payout eligibility | Fully reversed transfers are excluded; remaining amount is used after partial reversal of a released transfer |
| Ledger immutability and balance | Direct update and delete remain rejected; postings balance |
| Finance permissions | Finance can read payments; platform admin cannot |
| Platform-admin separation | Admin is not a finance administrator and cannot release or settle |
| Team and organization access | Existing assignment authorization tests still pass |
| Production fake-adapter protection | Production boot with fake still fails |

No previous security protection was weakened. No new high-risk financial-integrity defect was found in Stage B.

Stage B does not declare real-money readiness. Remaining medium and low items from section 2 are still open. MySQL locking was not independently exercised.

## 5. Stage C — Payment gateway and commercial readiness

Gateway integration is **BLOCKED**.

No Razorpay or Cashfree merchant approval, sandbox account, key, webhook secret, or written commercial answer exists in this repository. Public provider documentation was checked only to list current published requirements. That documentation is not RebbaStudio approval.

Official pages consulted:

- [Razorpay Route](https://razorpay.com/docs/payments/route)
- [Razorpay Route FAQs](https://razorpay.com/docs/payments/route/faqs)
- [Cashfree Easy Split vendor KYC](https://www.cashfree.com/docs/payments/split/vendor/kyc)
- [Cashfree add Easy Split vendor](https://www.cashfree.com/docs/payments/split/vendor/add)

| Item | Status | Evidence |
| --- | --- | --- |
| 1. Provider account and business approval | Blocked by external approval | No merchant account or approval letter is present |
| 2. Marketplace/platform eligibility | Blocked by external approval | Razorpay public Route pages currently describe turnover and payer-payee transparency requirements. RebbaStudio eligibility is unconfirmed |
| 3. Seller onboarding and KYC | Blocked by external approval | Local seller rows store simulated status only. No KYC documents are collected. Cashfree public KYC lists are documentation, not an accepted RebbaStudio process |
| 4. INR-only processing | Implemented and tested in simulation | Checkout and capture reject non-INR assignments |
| 5. Commission configuration and versioning | Implemented, commercially unset | Rules can be versioned. Local database has no commission rule. No RebbaStudio rate was invented |
| 6. Payment capture | Implemented and tested with the fake adapter | Capture requires a provider fetch. Live capture is disabled |
| 7. Seller transfer and settlement | Implemented and tested with the fake adapter | Hold, release, reversal, and simulated payout exist. No live transfer was made |
| 8. Refunds and partial refunds | Implemented and tested with the fake adapter | Cumulative reversals now hold |
| 9. Disputes and chargebacks | Simulated finance outcomes only | Provider chargeback events are not implemented |
| 10. Payout timing and settlement holds | Blocked by business decision | `PAYMENT_RELEASE_RULE` is empty. Local release stays blocked |
| 11. Webhook signatures and retry | Implemented for the fake adapter | HMAC verification fails closed when the secret is empty. Live provider signature schemes are not integrated |
| 12. Reconciliation and transaction reporting | Not implemented for a live provider | Local ledger exists. No provider settlement report is fetched |
| 13. Provider fees and applicable taxes | Blocked by business decision | `PAYMENT_FEE_BEARER` is empty. Fee posting stays blocked |
| 14. Business, legal, and compliance approvals | Requires business/legal review | Terms and privacy pages state that they are not counsel-reviewed |

The authorized business owner must handle provider agreements, financial onboarding, KYC, commission, fee bearer, release rule, refund window, and legal terms. This plan does not invent those values.

## 6. Stage D — Approved gateway sandbox integration

**BLOCKED. Sandbox integration was not performed.**

Approval and sandbox credentials were unavailable. No guessed gateway adapter was written. No production credential was used. Real payments remain disabled.

Exact blockers:

1. No written Razorpay Route or Cashfree Easy Split approval for RebbaStudio.
2. No sandbox key, secret, or webhook secret.
3. No confirmed hold, refund, reversal, or settlement behavior for a RebbaStudio account.
4. Commission rate, fee bearer, and release rule are unset.
5. Production must not boot with the fake adapter, and no live adapter exists.

Provider-independent simulated testing continued.

## 7. Stage E — End-to-end financial testing

Isolated PHPUnit databases and temporary SQLite files were used. The local SQLite database was not reset.

The Vue application still has no checkout, refund, payout, or transaction-history screens. Stage E therefore exercised the API and services. Frontend payment workflows are **not implemented**.

### 7.1 Hiring organization

| Step | Result |
| --- | --- |
| Create project, receive proposal, accept INR proposal, create assignment | Existing commercial and marketplace tests pass |
| Start checkout | Simulated intent created from the assignment snapshot |
| Verify payment status | Confirm after provider fetch records `captured` |
| Complete assignment | Assignment completion remains a marketplace action; it does not capture money |
| Request refund where permitted | Hiring studio or finance can refund; unauthorized users cannot |
| Review transaction history | Payment read API exists. No dedicated history UI exists |

### 7.2 Freelancer / VFX team / studio

| Step | Result |
| --- | --- |
| Seller onboarding state | Simulated seller account can be started and finance-verified |
| Payment eligibility | Inactive seller or missing commission blocks checkout |
| Assignment payment visibility | Assignee can read the payment |
| Transfer visibility | Transfer is created on capture; no seller transfer UI exists |
| Partial and full refund visibility | Payment `refunded_paise` and status update; no seller refund UI exists |
| Payout eligibility | Seller cannot settle a payout |
| Payout history | No seller payout-history API or UI exists |

### 7.3 Finance administrator

| Step | Result |
| --- | --- |
| Finance-only access | Finance can read payments; platform admin cannot |
| Payment, transfer, payout, refund, dispute review | Filament payment and ledger resources are finance-only and read-only |
| Refund and dispute processing | Finance API and services work in simulation |
| Reconciliation | Ledger postings balance; no live provider reconciliation job exists |
| Ledger visibility | Finance-only Filament resource |
| Audit history | Payment and dispute audit rows are written |

### 7.4 Security and failure matrix

| Case | Result |
| --- | --- |
| Unauthorized checkout | Pass |
| Unauthorized refund | Pass |
| Unauthorized payout | Pass |
| Duplicate payment requests | Pass |
| Duplicate webhook events | Pass, existing test |
| Invalid webhook signatures | Pass |
| Confirm without provider payment | Pass |
| Provider capture failure | Pass, intent `failed`, 0 payments |
| Transfer timeout then fetch | Pass, existing test |
| Multiple partial refunds | Pass |
| Full refund after partial refund | Pass |
| Refund during open dispute | Pass |
| Lost and won dispute outcomes | Pass |
| Payout during refund processing | Pass, only one side succeeds |
| Concurrent checkout, refund, and payout | Pass for one surviving financial result |
| Ledger posting failure / reversal insert failure | Pass, full rollback |
| Database transaction rollback | Pass |

`PaymentFinancialMatrixTest`: 8 passed.

## 8. Stage F — Production-readiness assessment

Local inspection on 21 December 2026:

- `APP_ENV=local`
- `APP_DEBUG=true`
- Database: SQLite
- Queue: database
- Cache and session: database
- Mail: log
- Redis: documented as not installed
- `PAYMENT_PROVIDER=fake`
- `PAYMENT_WEBHOOK_SECRET`, `PAYMENT_FEE_BEARER`, and `PAYMENT_RELEASE_RULE` empty
- Object storage, Bunny Stream, and LiveKit credentials empty
- Frontend API default remains local

| Area | Classification |
| --- | --- |
| Application environment | Implemented for local use. Production `APP_ENV` and `APP_DEBUG=false` are not configured |
| Debug configuration | Local debug is enabled. Production debug-off is documented, not deployed |
| Database choice | Local SQLite. Production MySQL is documented and not verified with this payment suite |
| Queue worker | Database queue is configured. A production worker was not observed |
| Redis | Not available locally. Queue currently uses the database |
| Mail delivery and verification | Implemented. Local mail is log-only. Inbox delivery is not live-tested |
| S3/Wasabi storage | Implemented, blocked by credentials |
| Private media authorization | Implemented and tested |
| Bunny Stream | Implemented, blocked by credentials |
| LiveKit | Implemented, blocked by credentials |
| Payment gateway approval and configuration | Blocked by external approval |
| Webhook security | Simulated HMAC implemented. Live provider webhook security not implemented |
| Admin and finance permissions | Implemented and tested. Finance remains explicit |
| Backups and recovery | No production backup or restore procedure was found |
| Logging and monitoring | Local stack log exists. Production monitoring is not configured |
| Rate limiting | API and auth limiters exist |
| API error handling | Conflict 409, integration 503, lock retry 409 |
| Legal pages and commercial policies | Require business/legal review |
| Privacy and data retention | Operational privacy copy exists. Counsel review and retention policy remain open |
| Deployment and rollback procedures | Production deployment was not started. No verified rollback runbook was found |
| Secret management | `.env` is local. Production secret hosting is not configured |
| Frontend/backend production URLs | Local URLs only |

Production launch is **NO-GO**.

## 9. Test results

Full backend suite, from `backend/`:

```text
php artisan test
Tests:    110 passed (794 assertions)
Duration: 31.86s
```

Payment suites:

- `PaymentFoundationTest`: 11 passed
- `PaymentSecurityRemediationTest`: 15 passed
- `PaymentDisputeRefundReconciliationTest`: 10 passed
- `PaymentTransferReversalReconciliationTest`: 10 passed
- `PaymentFinancialMatrixTest`: 8 passed

Frontend:

```text
npx vue-tsc --noEmit
exit 0

npm run build
succeeded
```

API routes: `php artisan route:list --path=api/v1` listed 94 routes, including checkout, confirm, refund, dispute, finance release, and finance payout.

Failed tests: none.

## 10. Local database after this plan

Read-only inspection after the forward migration:

| Check | Result |
| --- | --- |
| Assignments 1–4 | USD amounts unchanged |
| Assignment 5 | INR `9500000`, active, unchanged |
| `payments` | 0 |
| `payment_intents` | 0 |
| `ledger_postings` | 0 |
| `refunds` | 0 |
| `seller_transfers` | 0 |
| `transfer_reversals` | 0 |
| `payouts` | 0 |
| `seller_accounts` | 0 |
| `commission_rules` | 0 |

## 11. Remaining blockers

1. Written provider approval and sandbox access.
2. Live adapter, live webhook verification, and sandbox evidence.
3. Commission rate, fee bearer, release rule, and refund window.
4. Seller KYC and payout onboarding with the chosen provider.
5. Counsel-reviewed terms, privacy, refund, and marketplace commercial policies.
6. Production MySQL, debug off, real mail, queue worker, object storage, and secret hosting.
7. Backup, monitoring, and deployment rollback procedures.
8. Frontend checkout and finance workflows, if the product UI must expose them.
9. MySQL concurrency verification.
10. Remaining medium items: SQLite lock errors, public `transition()`, finance 409 responses, application-only refund posting uniqueness.

## 12. Status by scope

| Scope | Decision |
| --- | --- |
| Stage A simulated transfer-reversal integrity | GO for the simulated refund and payout records |
| Stage B independent re-audit of that simulated scope | GO. No new high-risk defect found |
| Stage C gateway readiness | BLOCKED |
| Stage D sandbox integration | BLOCKED. Not performed |
| Stage E simulated end-to-end matrix | GO for API and service simulation. Frontend payment UI is not implemented |
| Stage F production readiness | NO-GO |
| Real payment capture | NO-GO |
| Production launch | NO-GO |

## 13. Exact next action required from the project owner

1. Choose Razorpay Route or Cashfree Easy Split and obtain written approval plus sandbox credentials.
2. Confirm in writing whether RebbaStudio meets that provider's current marketplace eligibility rules.
3. Record the commission rate, fee bearer, release rule, and refund window.
4. Provide counsel-reviewed legal and commercial terms before any public payment launch.
5. Do not enable real capture until a later independent sandbox audit passes.

Until those owner actions exist, keep `PAYMENT_PROVIDER` unset in any shared environment and keep real payment capture disabled.

## 14. Pre-sandbox technical readiness review

Date: 21 December 2026

Independent review of the remaining medium-risk findings before any gateway sandbox work. Application code was inspected directly. Isolated SQLite files and PHPUnit `:memory:` were used. The local SQLite database was not reset, deleted, or overwritten. `migrate:fresh` was not run on the local database. No real payment was created. No gateway credential or approval was invented. Security controls were not weakened. Application code was not changed.

### 14.1 Decision

**NO-GO** for gateway sandbox integration.  
**NO-GO** for real payment capture.

SQLite simulated checkout, refund, reversal, and payout paths held under independent retest. That is not enough to start sandbox integration. MySQL transaction and row-locking behavior remains untested. Several medium findings remain open. Provider approval and sandbox credentials are still absent.

### 14.2 Findings and severity

| ID | Finding | Severity | Verified result |
| --- | --- | --- | --- |
| M1 | SQLite concurrent losers receive `database is locked` | Medium | Confirmed. Same-key checkout, overlapping refunds, and refund-versus-payout races each left one successful writer. The loser received a raw SQLite lock error. HTTP maps that error to 409 with `retryable: true`. A later retry of the checkout loser returned the existing intent. A later retry of the overlapping 400000 refund was rejected with `The refund amount is not available.` |
| M2 | SQLite `lockForUpdate()` compiles to an empty string. MySQL locking is unverified | Medium | Confirmed on SQLite: `select * from "payments" where "payments"."id" = ?`. Laravel MySQL grammar would emit `for update`, but that was not executed against MySQL |
| M3 | Finance authorization failures return 409 | Medium | Confirmed. A platform administrator payout request returned 409 with `Only a finance administrator can record a simulated settlement.` Payment read by that administrator returned 403. Finance payment read returned 200 in the follow-up check and in PHPUnit |
| M4 | `PaymentStateService::transition` is public and does not post the ledger | Medium | Confirmed. A direct call changed a captured payment to `refunded` with 0 refund rows. `seller_payable` stayed 576000 credit and `gateway_clearing` stayed 640000 debit. A later refund was rejected because the payment was no longer refundable. No HTTP route calls `transition` directly |
| M5 | Refund ledger uniqueness is application-only | Medium | Confirmed. A second `postRefund` for the same refund reference was rejected. `ledger_postings` has no unique index on `reason`. Capture uniqueness is enforced by `ledger_postings_one_capture_per_payment` |
| M6 | Duplicate delivery of an unprocessed webhook does not process the stored event | Medium | Confirmed. A stored `received` event was returned unchanged by a duplicate signed delivery. `payments:recover-webhooks` later processed it. Recovery depends on the scheduler or a manual command |
| M7 | Hold release locks the transfer before the payment. Refund and payout lock the payment before the transfer | Medium | Confirmed by code inspection. This lock-order inversion can deadlock on MySQL. It was not executed on MySQL |
| L1 | `LedgerService::reverse` remains unused by payment services | Low | Unchanged |
| L2 | Provider dispute webhooks are not implemented | Low | Unchanged |

No new high-risk overspend or duplicate-capture defect was found on SQLite.

### 14.3 Files changed

Only this master report was updated.

No application file, migration, or test file was changed in this review.

### 14.4 Tests executed

Full backend suite:

```text
php artisan test
Tests:    110 passed (794 assertions)
Duration: 28.97s
```

Independent isolated checks:

- SQLite `lockForUpdate()` SQL compilation
- sequential checkout replay and second open checkout rejection
- three refunds totaling 640000 paise
- duplicate refund ledger posting rejection
- public status transition without ledger posting
- duplicate delivery of an unprocessed webhook, then recovery
- platform-admin payout denial and finance payment read
- HTTP mapping of a SQLite lock error
- concurrent same-key checkout, then loser retry
- concurrent 400000 refunds, then loser retry
- concurrent full refund and payout
- local SQLite read-only inspection before and after the review

Failed tests: none.

PHPUnit used SQLite `:memory:` through `RefreshDatabase`. Independent scripts created empty temporary SQLite files, ran `migrate --force`, and deleted those files afterward.

### 14.5 SQLite verification

Verified:

| Check | Result |
| --- | --- |
| `lockForUpdate()` | No-op. SQL has no `FOR UPDATE` clause |
| Busy timeout | Configured as 5000 ms |
| Sequential checkout replay | Same intent returned. One intent row |
| Second open checkout | Rejected |
| Concurrent same-key checkout | One intent. Loser received `database is locked`. Retry returned intent 1 |
| Three refunds | Payment `refunded`, 3 refunds, 3 reversals, transfer `reversed` at 0, seller payable 0, debit 1280000, credit 1280000 |
| Concurrent 400000 refunds | One refund of 400000, one reversal, transfer 216000, ledger balanced. Loser lock error. Retry rejected. No overspend |
| Concurrent refund and payout | Refund succeeded. Payout received `database is locked`. Payment `refunded`, transfer `reversed` at 0, 0 payouts |
| Transfer reversal uniqueness | `transfer_reversals_refund_id_unique` present |
| Ledger balance after refunds | Debit equalled credit. Clearing and payable accounts ended at 0 |
| Local database | Assignments 1–4 remained USD. Assignment 5 remained INR `9500000`. Payment tables remained empty |

SQLite serializes writers. The observed safety came from that writer lock, unique constraints, and conditional updates, not from `lockForUpdate()`.

### 14.6 MySQL verification

**Untested.**

Evidence:

- Local `.env` uses `DB_CONNECTION=sqlite`. MySQL host, database, username, and password are commented out.
- No `.env.testing` or MySQL PHPUnit configuration exists.
- MySQL Server 8.0 is listening on port 3306. MySQL Server 26.7 is listening on port 3305.
- A connection as `root` with an empty password was denied on both ports.
- No other MySQL test credential is configured in the repository.

Because a properly configured test database was not available, this review did not create a MySQL schema, run migrations on MySQL, or execute `SELECT ... FOR UPDATE`. MySQL generated-column indexes, ledger triggers, deadlocks, and lock-wait behavior remain assumptions.

Migration compatibility notes from inspection only:

- `2026_12_21_190000_harden_payment_foundation_constraints.php` has a MySQL branch for generated columns and ledger triggers.
- `2026_12_21_200000_reconcile_transfer_reversal_amounts.php` uses Schema builder calls and a unique index on nullable `refund_id`. That migration was applied on local SQLite. It was not applied on MySQL.
- Those notes are not MySQL test results.

### 14.7 Remaining concurrency risks

1. SQLite clients can still receive `database is locked` instead of the winning result. API callers must retry the 409.
2. MySQL `FOR UPDATE` behavior is unverified.
3. Hold release locks the transfer, then the payment. Refund and payout lock the payment, then the transfer. That inversion is a MySQL deadlock risk.
4. A public `transition()` call can mark a payment refunded without a refund, reversal, or ledger posting.
5. Refund posting uniqueness depends on an application check plus payment-row serialization.
6. A provider retry of a webhook that was stored but not processed returns the stored `received` event and does not process it. Recovery must run.
7. Current webhook receipt processes inline. It does not dispatch a queue job. `QUEUE_CONNECTION=database` is unused by this payment webhook path.

### 14.8 Sandbox integration prerequisites

Sandbox integration stays blocked until all of the following exist:

1. Written provider approval and sandbox credentials from the business owner.
2. A configured MySQL test database, then a passing payment suite and concurrency review on that database.
3. A single lock order for payment and transfer rows, verified on MySQL.
4. Commission rate, fee bearer, release rule, and refund window recorded by the business.
5. Live webhook signature verification for the approved provider.
6. Confirmation that `PaymentStateService::transition` cannot desynchronize payment status from the ledger, or that every caller is constrained.
7. A running scheduler or worker for `payments:recover-webhooks`.
8. Real payment capture remaining disabled until a later independent sandbox audit passes.

### 14.9 Local database after this review

| Check | Result |
| --- | --- |
| Assignments 1–4 | USD amounts unchanged |
| Assignment 5 | INR `9500000`, active, unchanged |
| `payments` | 0 |
| `payment_intents` | 0 |
| `ledger_postings` | 0 |
| `refunds` | 0 |
| `seller_transfers` | 0 |
| `payouts` | 0 |

### 14.10 Status after this review

| Scope | Decision |
| --- | --- |
| SQLite simulated financial integrity | Verified for the scenarios in section 14.5 |
| MySQL transaction and row locking | Untested. NO-GO to treat as verified |
| Pre-sandbox technical readiness | NO-GO |
| Gateway sandbox integration | NO-GO. BLOCKED |
| Real payment capture | NO-GO |
| Production launch | NO-GO |
