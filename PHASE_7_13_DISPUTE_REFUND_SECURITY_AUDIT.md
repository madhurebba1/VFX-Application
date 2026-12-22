# Phase 7.13 — Independent Dispute and Refund Security Audit

Date: 21 December 2026

Independent audit of the Phase 7.12 dispute and refund reconciliation. Application code, migrations, and existing database records were not changed. No gateway was configured. No credential was added. No real transaction was processed. `migrate:fresh` was not run on the local database.

Documents read:

- `PHASE_7_9_FINANCIAL_FOUNDATION_AUDIT.md`
- `PHASE_7_10_FINANCIAL_SECURITY_REMEDIATION.md`
- `PHASE_7_11_FINANCIAL_SECURITY_RE_AUDIT.md`
- `PHASE_7_12_DISPUTE_REFUND_RECONCILIATION.md`

Implementation inspected: `RefundService`, `DisputeService`, `LedgerService`, `CheckoutService`, `PaymentStateService`, `TransferService`, `PayoutService`, `WebhookService`, `PaymentAdapterGuard`, payment controllers, ledger models, the Phase 7.10 constraint migration, and the payment tests.

All payment amounts below use 640000 paise. The hypothetical test commission is 1000 basis points. That rate is not a RebbaStudio commission rate. Account balances use debit minus credit.

## 1. Decision

**NO-GO.**

Phase 7.12 closed the Phase 7.11 clearing-account and dispute-close defects. A full refund after a lost dispute now leaves `gateway_clearing` and `dispute_clearing` at zero. A full refund during an open dispute closes that dispute as `refund_settled` and does not post `dispute_won`. An authorized hiring-organization manager can replay the same checkout key.

A remaining high-risk integrity defect is open. After the first partial refund, the seller transfer becomes `partially_reversed`. Later refunds update the payment and the ledger, but they do not create another transfer reversal and they do not reduce the transfer amount. After two 20000 refunds and a final 600000 refund, the payment is `refunded` and `seller_payable` is 0, while the transfer remains `partially_reversed` at 558000 with only one reversal row.

Real payment capture remains **NO-GO**. Real payment integration remains **NO-GO**.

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

PHPUnit used SQLite `:memory:`. Additional checks used `:memory:` or temporary SQLite files under the user temp directory. The local application database was not written.

## 3. Refund ledger verification

### 3.1 Full refund after a lost dispute

Expected after the refund: `gateway_clearing` 0, `dispute_clearing` 0, `seller_payable` 0, `platform_commission` 0, payment `refunded`, dispute `lost`, no `dispute_won` posting.

Actual: those balances matched. Debit 1920000. Credit 1920000. One refund row, one refund posting, one transfer reversal. Transfer `reversed` at 0.

The refund credited `dispute_clearing`, not `gateway_clearing`.

**Result.** Pass.

### 3.2 Full refund during an open dispute

Expected: same zero clearing and payable balances, payment `refunded`, dispute `resolved` / `refund_settled`, no `dispute_won` posting. A later finance `won` call must leave that close reason unchanged.

Actual: balances matched. Dispute outcome stayed `refund_settled`. Payment stayed `refunded`.

**Result.** Pass.

### 3.3 Partial refund during an open dispute

Expected after 20000: `gateway_clearing` 0, `dispute_clearing` 620000, `seller_payable` 558000 credit, `platform_commission` 62000 credit, payment `disputed`, dispute still `open` with no outcome.

Actual: those ledger and state values matched. Transfer became `partially_reversed` at 558000. One reversal row.

**Result.** Pass for the first partial refund.

A second 20000 refund during the same open dispute left payment `disputed` and `refunded_paise` 40000, but the transfer stayed at 558000 with one reversal. See section 7.

### 3.4 Refund after dispute clearing

Expected after a won dispute: `gateway_clearing` 640000, `dispute_clearing` 0, payment `captured`. Expected after the later full refund: all four accounts 0, payment `refunded`.

Actual after win: `gateway_clearing` 640000, `dispute_clearing` 0, seller 576000 credit, commission 64000 credit. Actual after refund: all four accounts 0. Debit 2560000. Credit 2560000. The refund credited `gateway_clearing`.

**Result.** Pass.

### 3.5 Multiple partial refunds followed by a full refund

| Stage | Expected ledger | Actual ledger | Expected transfer | Actual transfer |
| --- | --- | --- | --- | --- |
| After first 20000 | `gateway_clearing` 620000; seller 558000 credit; commission 62000 credit | Matched | `partially_reversed`, 558000, 1 reversal | Matched |
| After second 20000 | `gateway_clearing` 600000; seller 540000 credit; commission 60000 credit | Matched | `partially_reversed`, 540000, 2 reversals | `partially_reversed`, **558000**, **1 reversal** |
| After final 600000 | all clearing and payable accounts 0; payment `refunded` | Ledger matched; payment `refunded` | `reversed`, 0, 3 reversals | **`partially_reversed`, 558000, 1 reversal** |

Debit equalled credit at every stage. The ledger is internally consistent. The transfer record is not.

**Result.** Fail. See finding H1.

### 3.6 Duplicate refund requests

Expected: the same idempotency key returns the same refund, one refund row, one refund posting. A second ledger post for the same refund reference is rejected.

Actual: sequential replay returned the same refund. One refund and one refund posting remained. `LedgerService::postRefund` rejected a second posting for that reference. Final clearing accounts were 0.

**Result.** Pass for sequential duplicate requests.

## 4. Dispute state verification

| Scenario | Expected | Actual | Result |
| --- | --- | --- | --- |
| Partial refund during open dispute | Dispute stays `open`, outcome empty, payment `disputed` | Matched | Pass |
| Full refund during open dispute | Dispute `resolved` / `refund_settled` | Matched | Pass |
| Refund postings | No `dispute_won` posting from a refund | 0 `dispute_won` postings on lost-then-refund and open-then-refund | Pass |
| Later finance `won` after `refund_settled` | Outcome stays `refund_settled` | Matched | Pass |
| Later finance `lost` after `refund_settled` | Outcome stays `refund_settled` | Matched | Pass |
| Later finance `won` after `lost` | Rejected; outcome stays `lost`; payment stays `disputed` | `This dispute is already resolved.` | Pass |
| Duplicate dispute open | Second open rejected; one dispute; one hold posting | Matched | Pass |
| Delayed dispute events | No delayed dispute processor | `WebhookService` has no dispute handler. Dispute open is a synchronous authorized service call | Pass, with the limitation that delayed provider dispute events are not implemented |
| Dispute open after full refund | Rejected | `This payment cannot be disputed.` | Pass |

## 5. Concurrency and idempotency

SQLite `lockForUpdate()` remains a no-op. Concurrent losers in these checks often received `database is locked`. The HTTP renderer maps that message to HTTP 409 with `retryable: true`. The command-line workers surface the raw lock error. Each race used a temporary SQLite file that was deleted afterward.

| Race | First result | Second result | Retry of the loser | Final rows |
| --- | --- | --- | --- | --- |
| Same-key full refunds | One refund created | `database is locked` on the fake refund insert | Returned the existing refund id 1 | 1 refund, 1 refund posting, payment `refunded` 640000 |
| Different-key full refunds | One refund created | `database is locked` | `This payment cannot be refunded.` | 1 refund, 1 refund posting, 1 fake refund record |
| Refund and dispute open | Refund succeeded | `database is locked` on dispute insert | Sequential open after refund is rejected | Payment `refunded`; 0 disputes; ledger balanced |
| Concurrent `won` and `lost` | `lost` recorded | `This dispute is already resolved.` | Not needed | Dispute `lost`; payment `disputed`; 0 `dispute_won` postings |
| Concurrent hold release | One transfer `released` | `database is locked` | `Only a held transfer can be released.` | Transfer `released`; 1 `released` audit row |

These races did not create two refunds, two dispute outcomes, or two releases. A concurrent loser can still receive a lock error instead of the existing result. On an API request that lock error is a retryable 409.

Halfway capture failure still rolled back: 0 payments, 0 postings, intent stayed `open`.

## 6. Ledger integrity

| Check | Expected | Actual | Result |
| --- | --- | --- | --- |
| Capture balance | Debit 640000, credit 640000 | Matched in every capture used by this audit | Pass |
| Refund and dispute postings | Each posting balances in paise | Debit equalled credit in every scenario above | Pass |
| Clearing accounts after 7.12 paths | Lost-then-refund and open-then-refund end at zero | Matched | Pass |
| Direct SQL update of a posting | Rejected | Rejected | Pass |
| Direct SQL delete of ledger entries | Rejected | Rejected | Pass |
| `LedgerService::reverse` | New reversal posting; original kept | New `reversal` posting pointed at the capture posting. Original remained. After reversing the capture lines, clearing and payable accounts were 0 | Pass for immutability and new entries |
| Duplicate refund reference | Second posting rejected | Rejected | Pass |
| Duplicate capture posting | Unique capture key | Present on the local database; existing test still passes | Pass |

`LedgerService::reverse` is unused by the payment services. An isolated reverse of a capture posting zeroed the ledger while the payment stayed `captured` and the transfer stayed `held`. That path is not reachable from the current refund or dispute services.

Refund posting uniqueness is enforced in application code by refund reference. There is no database unique key on `ledger_postings.reason`.

## 7. Remaining vulnerability

### H1. Later refunds do not reverse the seller transfer

**Risk.** High.

`RefundService` creates a transfer reversal only when the transfer is `held` or `released`:

```108:122:backend/app/Services/RefundService.php
            if ($locked->transfer && in_array($locked->transfer->status, [TransferStatus::Held, TransferStatus::Released], true)) {
                TransferReversal::query()->create([
                    ...
                ]);
                $locked->transfer->update([
                    'amount_paise' => max(0, $locked->transfer->amount_paise - $sellerReversal),
                    'status' => $sellerReversal >= $locked->seller_payable_paise ? TransferStatus::Reversed : TransferStatus::PartiallyReversed,
                ]);
            }
```

The first partial refund moves the transfer to `partially_reversed`. Every later refund skips that block.

Independent result after refunds of 20000, 20000, and 600000:

| Record | Expected | Actual |
| --- | --- | --- |
| Payment | `refunded`, `refunded_paise` 640000 | Matched |
| Ledger `seller_payable` | 0 | 0 |
| Refund rows | 3 | 3 |
| Transfer reversals | 3 | **1** |
| Transfer status | `reversed` | **`partially_reversed`** |
| Transfer amount | 0 | **558000** |

The same skip happened for a second partial refund during an open dispute: `refunded_paise` 40000, transfer still 558000, one reversal.

Hold release still requires a `held` transfer, and payout still requires a `released` transfer, so this defect does not currently release or pay the leftover transfer amount. The payment, the ledger, and the seller transfer still disagree. Phase 7.6 requires a refund to record the transfer reversal separately and to keep those records in agreement.

## 8. Regression of earlier controls

| Control | Independent result |
| --- | --- |
| Production boot with `PAYMENT_PROVIDER=fake` | Failed: `The simulated payment adapter cannot run in production.` |
| Production boot with empty provider | Booted; gateway resolve failed closed |
| Staging boot with `fake` | Booted; gateway resolve required local or testing |
| Signed webhook with no provider payment | Event `failed`; 0 payments |
| Capture after snapshot change | Blocked; 0 payments |
| Browser capture denial | Existing test still passes; capture patch remains 403 |
| Checkout idempotency | Existing scoped-key and concurrent checkout tests passed |
| Hiring-organization manager replay | Same intent returned; unauthorized seller denied; 1 intent |
| Finance permissions | Platform admin payment read 403; finance read 200 |
| Hold release | Platform admin release 409; open dispute blocked release; transfer stayed `held` |
| Lost dispute does not auto-refund | Existing test still passes |
| Stale webhook recovery | Existing test still passes |

## 9. Tests actually executed

Full backend suite, from `backend/`:

```text
php artisan test
Tests:    92 passed (662 assertions)
Duration: 19.25s
```

`PaymentFoundationTest`: 11 passed.  
`PaymentSecurityRemediationTest`: 15 passed.  
`PaymentDisputeRefundReconciliationTest`: 10 passed.

Frontend:

```text
npx vue-tsc --noEmit
exit 0

npm run build
succeeded
```

Independent isolated checks:

- full refund after a lost dispute
- full refund during an open dispute
- partial refund during an open dispute
- second partial refund during an open dispute
- refund after a won dispute
- two partial refunds followed by a full refund
- duplicate sequential refund requests
- duplicate refund ledger posting
- later finance outcomes after `refund_settled` and after `lost`
- duplicate dispute open
- dispute open after full refund
- ledger SQL immutability and reversal
- halfway capture rollback
- webhook forgery
- snapshot change at capture
- finance read permissions
- hold-release restrictions
- manager checkout replay
- concurrent same-key refunds
- concurrent different-key full refunds
- concurrent refund and dispute open
- concurrent dispute outcomes
- concurrent hold release
- production and staging fake-adapter boots
- local SQLite read-only inspection

The committed suite does not cover a second partial refund or a full refund after an earlier partial refund. Those paths were verified outside the suite.

## 10. Risk classification

| ID | Item | Class | Status |
| --- | --- | --- | --- |
| H1 | Later refunds skip transfer reversal after the first partial refund | High | Open |
| M1 | SQLite concurrent losers can receive `database is locked` | Medium | Open |
| M2 | SQLite `lockForUpdate()` is a no-op; MySQL suite not run | Medium | Open |
| M3 | Finance authorization failures still return 409 | Medium | Open |
| M4 | `PaymentStateService::transition` remains public | Medium | Open |
| M5 | Refund posting uniqueness is application-only | Medium | Open |
| L1 | `LedgerService::reverse` is unused and would desynchronize payment status if called | Low | Open |
| L2 | Delayed provider dispute events are not implemented | Low | Open |
| R1 | Phase 7.12 lost-dispute and open-dispute refund ledger | High, previously open | Resolved |
| R2 | Phase 7.12 refund-settled dispute close | High, previously open | Resolved |
| R3 | Phase 7.12 manager checkout replay | Medium, previously open | Resolved |

## 11. Required next work

1. Record a transfer reversal for every refund, including refunds after the transfer is already `partially_reversed`.
2. Reduce the transfer amount on every refund, and mark the transfer `reversed` when the seller payable is fully reversed.
3. Add committed tests for a second partial refund and for a full refund after an earlier partial refund. Assert reversal count, transfer amount, and transfer status.
4. Keep the Phase 7.12 clearing-account and `refund_settled` rules unchanged.

## 12. Real payment integration

The Phase 7.12 ledger and dispute-state fixes hold under independent retest. A later refund can still leave the seller transfer out of agreement with the payment and the ledger.

**NO-GO** for treating Phase 7.12 as a completed financial-integrity remediation.  
**NO-GO** for real payment integration.  
Real payment capture remains **NO-GO**.
