# Phase 7.12 — Dispute and Refund Reconciliation

Date: 21 December 2026

This phase resolves the Phase 7.11 dispute, refund, and checkout-replay findings. It does not connect Razorpay or Cashfree, capture real money, pay a seller, add credentials, or configure a commission rate. Historical assignments were not rewritten. `migrate:fresh` was not run on the local database.

Documents read:

- `PHASE_7_6_PAYMENT_ARCHITECTURE_RECONCILIATION.md`
- `PHASE_7_8_PAYMENT_FOUNDATION_IMPLEMENTATION.md`
- `PHASE_7_9_FINANCIAL_FOUNDATION_AUDIT.md`
- `PHASE_7_10_FINANCIAL_SECURITY_REMEDIATION.md`
- `PHASE_7_11_FINANCIAL_SECURITY_RE_AUDIT.md`

## 1. Decision

**GO for another independent security review.**

The Phase 7.11 high-risk ledger and dispute defects are closed. A refund after a lost dispute now clears `dispute_clearing` and leaves `gateway_clearing` at zero. A full refund during an open dispute closes that dispute as `refund_settled` and does not fabricate a won or lost outcome. An authorized hiring-organization manager can replay the same checkout key and receive the existing intent.

Real payment capture remains **NO-GO**. Real payment integration remains **NO-GO**.

No real payment was processed. Local SQLite still has zero payment rows, zero seller accounts, zero commission rules, and zero ledger postings. Assignments 1–4 remain USD. Assignment 5 remains INR `9500000`.

## 2. Reproduction before the fix

The Phase 7.11 scenario was reproduced on SQLite `:memory:`.

Payment amount: 640000 paise. Hypothetical test commission: 1000 basis points. That rate is not a RebbaStudio commission rate.

### After capture

| Account | Meaning | Balance |
| --- | --- | --- |
| `gateway_clearing` | Funds the provider holds for the platform | 640000 debit |
| `seller_payable` | Amount owed to the seller | 576000 credit |
| `platform_commission` | Platform commission recognized at capture | 64000 credit |

### After dispute open

The dispute hold moves the captured funds out of gateway clearing:

| Account | Debit | Credit |
| --- | --- | --- |
| `dispute_clearing` | 640000 | |
| `gateway_clearing` | | 640000 |

Balances: `gateway_clearing` 0, `dispute_clearing` 640000, `seller_payable` 576000 credit, `platform_commission` 64000 credit.

### After lost outcome, before the fix

A lost dispute recorded the outcome only. The withhold stayed in `dispute_clearing`. That part was correct.

### After later full refund, before the fix

`RefundService` posted a normal refund against `gateway_clearing`:

| Account | Debit | Credit |
| --- | --- | --- |
| `seller_payable` | 576000 | |
| `platform_commission` | 64000 | |
| `gateway_clearing` | | 640000 |

It did this even though those funds had already left `gateway_clearing`. Result: `gateway_clearing` **-640000**, `dispute_clearing` **640000**. Debit still equalled credit. The clearing accounts were wrong.

Root cause: the refund path always credited `gateway_clearing`. After a lost dispute it also skipped any dispute reverse posting, because the dispute was no longer `open`.

### Open dispute refund, before the fix

A refund while the dispute was still open first posted `dispute_won`, which restored `gateway_clearing`, then posted a normal refund. The ledger happened to clear, but the refund fabricated a win posting. The dispute stayed `open`. A later finance `won` outcome failed with `That payment status change is not allowed.` because the payment was already `refunded`.

## 3. Accounting treatment selected

Phase 7.6 section 6.6 says that if a dispute is lost, the refund is posted against remaining commission and seller payable, and `dispute_clearing` is cleared against `gateway_clearing` only for any amount the provider returns.

The selected treatment follows that rule:

1. If `dispute_clearing` for the payment is greater than zero, the funds are still withheld. The refund credits `dispute_clearing`.
2. If `dispute_clearing` is zero, the funds are in `gateway_clearing`. The refund credits `gateway_clearing`.
3. Seller payable and platform commission are reversed with the existing integer-division rule.
4. A refund never posts `dispute_won`. A win is recorded only by a finance dispute outcome.
5. Posted ledger rows are never edited or deleted. The correction is a new balanced posting.
6. Each refund posting stores the refund reference as its reason. A second posting for the same refund is rejected. A repeated idempotency key returns the existing refund and does not post again.

This is not a hardcoded 640000 result. The clearing account is chosen from the live `dispute_clearing` balance of that payment.

### Full refund after a lost dispute, after the fix

| Event | Lines |
| --- | --- |
| Capture | Debit `gateway_clearing` 640000; credit `seller_payable` 576000; credit `platform_commission` 64000 |
| Dispute hold | Debit `dispute_clearing` 640000; credit `gateway_clearing` 640000 |
| Lost outcome | No ledger posting |
| Refund | Debit `seller_payable` 576000; debit `platform_commission` 64000; credit `dispute_clearing` 640000 |

Final balances: `gateway_clearing` 0, `dispute_clearing` 0, `seller_payable` 0, `platform_commission` 0. Debit 1920000. Credit 1920000.

### Partial refund of 20000 after a lost dispute

Commission reversal: 2000. Seller reversal: 18000.

| Account | Final balance |
| --- | --- |
| `gateway_clearing` | 0 |
| `dispute_clearing` | 620000 debit |
| `seller_payable` | 558000 credit |
| `platform_commission` | 62000 credit |

The remaining withhold stays in `dispute_clearing`. Returning that remainder to `gateway_clearing` would require a provider-return event. That event is not part of the current foundation, so it was not invented.

## 4. State-transition rules

### Payment

| Current status | Event | Next status |
| --- | --- | --- |
| `captured` | Partial refund, no withhold | `partially_refunded` |
| `captured` | Full refund, no withhold | `refunded` |
| `disputed` | Partial refund while funds are withheld | `disputed` |
| `disputed` | Full refund | `refunded` |
| `disputed` | Finance records `won` | `captured`, or `partially_refunded` if any amount was already refunded |
| `disputed` | Finance records `lost` | `disputed` |

A partial refund while funds are withheld leaves the payment `disputed`. That keeps hold release blocked. Whether remaining seller funds after a lost dispute may later be released is a commercial decision. This phase does not make that decision.

### Dispute

| Current dispute | Event | Next dispute state |
| --- | --- | --- |
| none | Open on a captured or partially refunded payment | `open` |
| `open` | Second open attempt | Rejected. No second hold posting |
| `open` | Partial refund | Remains `open`. Outcome stays empty |
| `open` | Full refund | `resolved` / `refund_settled` |
| `open` | Finance `won` | `resolved` / `won`. Remaining withhold is restored to `gateway_clearing` |
| `open` | Finance `lost` | `resolved` / `lost`. Payment stays `disputed`. No automatic refund |
| `resolved` / `refund_settled` | Later finance `won` or `lost` | Unchanged. The recorded refund settlement is preserved |
| `resolved` / `won` or `lost` | Later finance outcome | Rejected as already resolved |

`refund_settled` is a close reason. It is not a fabricated win or loss. The original dispute row, amount, opener, and audit log remain.

A later finance outcome after a full refund does not attempt a payment-status transition. It returns the already closed `refund_settled` dispute.

## 5. Checkout replay

Checkout still authorizes with `managesProject`. An unauthorized seller or unrelated studio is rejected before any intent lookup.

Replay lookup now uses the assignment payer, the assignment id, and the idempotency key. The stored payer remains the project owner. An authorized hiring-organization manager, or the owner, can replay the same key and receive that assignment's existing intent. The lookup cannot return another assignment's intent.

The unique key remains `(payer_user_id, assignment_id, idempotency_key)`. One open intent per assignment is unchanged.

## 6. Files changed

- `backend/app/Services/LedgerService.php`
- `backend/app/Services/RefundService.php`
- `backend/app/Services/DisputeService.php`
- `backend/app/Services/CheckoutService.php`
- `backend/tests/Feature/PaymentDisputeRefundReconciliationTest.php`
- `backend/tests/Support/concurrent_org_checkout_prepare.php`
- `PHASE_7_12_DISPUTE_REFUND_RECONCILIATION.md`

The Vue application was not changed.

## 7. Migration details

No migration was required. `disputes.outcome` is already a nullable string, so `refund_settled` can be stored without a schema change. Ledger immutability triggers and the Phase 7.10 unique indexes were left in place.

The local SQLite database was not migrated in this phase because no schema change was needed. It was inspected read-only after the work.

## 8. Tests actually executed

Full backend suite, from `backend/`:

```text
php artisan test
Tests:    92 passed (662 assertions)
Duration: 19.01s
```

New tests in `PaymentDisputeRefundReconciliationTest`:

- full refund after a lost dispute
- partial refund after a lost dispute
- full refund while a dispute is open
- partial refund while a dispute is open, then a finance win
- finance outcome after a full refund
- duplicate refund requests
- duplicate dispute open
- clearing-account balances and balanced postings
- hiring-organization manager checkout replay
- unauthorized checkout replay
- concurrent manager checkout replay on a temporary SQLite file

Existing payment tests still passed:

- `PaymentFoundationTest`: 11 passed
- `PaymentSecurityRemediationTest`: 15 passed

Frontend:

```text
npx vue-tsc --noEmit
exit 0

npm run build
succeeded
```

Independent checks after the fix, on SQLite `:memory:` or isolated boot:

| Check | Result |
| --- | --- |
| Lost dispute then full refund | `gateway_clearing` 0; `dispute_clearing` 0; seller and commission 0 |
| Open dispute then full refund | No `dispute_won` posting; dispute `resolved` / `refund_settled`; later finance `won` returned the closed dispute |
| Production boot with `PAYMENT_PROVIDER=fake` | Failed closed |
| Local SQLite read | Assignments unchanged; financial tables empty |

## 9. Previous security controls

The Phase 7.9 and 7.11 controls still pass:

| Control | Result |
| --- | --- |
| Fake adapter production isolation | Pass. Production fake boot still fails |
| Webhook forgery prevention | Pass. Signed webhook without a provider payment still fails |
| Independent provider fetch before capture | Pass |
| Fresh assignment snapshot validation | Pass |
| Browser capture denial | Pass |
| Checkout concurrency and idempotency | Pass. Same-payer replay, scoped keys, and concurrent checkout still pass. Manager replay now also passes |
| Ledger immutability and rollback | Pass. Direct SQL update remains rejected. Capture posting remains unique |
| Dispute hold restrictions | Pass. Open and lost disputes still block release |
| Transfer and payout authorization | Pass. Existing payout and release tests still pass |
| Finance administrator restrictions | Pass. Platform admin still cannot read a payment or move finance money |

## 10. Remaining business-policy decisions

These were not invented:

- Commission rate, fee bearer, and release rule remain unset.
- A chargeback fee is still posted only when a provider reports it. No provider fee is invented.
- After a lost dispute and a partial refund, the remaining withhold stays in `dispute_clearing`. A later provider return of leftover withheld funds is not implemented.
- After a lost dispute, remaining seller funds stay unreleased while the payment is `disputed`. A later release of those funds would be a commercial decision.
- `refund_settled` closes an open dispute after a full refund. It does not decide a commercial winner.

## 11. Remaining limitations

- No live gateway adapter exists.
- Finance authorization failures still return HTTP 409 rather than 403.
- `PaymentStateService::transition` remains public.
- SQLite `lockForUpdate()` remains a no-op. Unique constraints, transactions, and the busy timeout remain the duplicate protection.
- The payment suite has not been executed against MySQL.
- Real capture, real payouts, and production webhook secrets remain out of scope.

## 12. Real payment integration

The simulated dispute and refund path now keeps clearing accounts, payment status, and dispute history in agreement. Another independent security review can re-check those paths.

Real payment capture remains **NO-GO**.
