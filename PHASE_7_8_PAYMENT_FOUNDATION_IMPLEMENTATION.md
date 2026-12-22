# Phase 7.8 — Gateway-Independent Payment Foundation Implementation

Date: 21 December 2026

This phase implements the payment foundation with a fake adapter. It does not contact Razorpay or Cashfree, capture real money, pay a seller, collect KYC, or configure a commission rate. Historical assignments were not rewritten. `migrate:fresh` was not run.

## 1. Result

The gateway-independent foundation is implemented and tested.

Real payment integration remains **NO-GO**.

No real payment was processed. Local SQLite has zero payment rows, zero seller accounts, zero commission rules, and zero ledger postings after the forward migration.

## 2. Database tables and relationships

Migration: `backend/database/migrations/2026_12_21_180000_create_payment_foundation_tables.php`

```text
assignments 1 --- * payment_intents
payment_intents 1 --- 0..1 payments
payments 1 --- 0..1 seller_transfers
seller_transfers 1 --- * transfer_attempts
payouts 1 --- * payout_items
seller_transfers 1 --- 0..1 payout_items
payments 1 --- * refunds
seller_transfers 1 --- * transfer_reversals
refunds 1 --- * transfer_reversals
assignments 1 --- * disputes
payments 1 --- * disputes
seller_accounts 1 --- * payment_intents
commission_rules 1 --- * payment_intents
ledger_postings 1 --- * ledger_entries
```

| Table | Purpose |
| --- | --- |
| `commission_rules` | Versioned rule. `rate_bps` stays null until finance records a rate. No rate is seeded. |
| `seller_accounts` | Freelancer or team seller reference, provider account reference, onboarding status, verification status. No KYC documents or bank credentials. |
| `payment_intents` | One checkout attempt. Copies the assignment snapshot. Status is `open`, `failed`, `expired`, or `closed`. |
| `payments` | Authoritative money status: `authorized`, `captured`, `partially_refunded`, `refunded`, `disputed`. |
| `seller_transfers` | Logical seller instruction for one payment. Does not store settlement id or UTR. |
| `transfer_attempts` | One provider call. Provider transfer reference is unique when present. |
| `payouts` | Settlement record. May group several transfers. |
| `payout_items` | Links one transfer to at most one payout. |
| `refunds` | Simulated refund with a unique idempotency key. |
| `disputes` | Simulated dispute on a payment. |
| `transfer_reversals` | Recovery of a seller transfer after a refund. |
| `ledger_postings` / `ledger_entries` | Append-only balanced posting and its debit or credit lines. |
| `webhook_events` | Unique provider event id and idempotency key. |
| `payment_audit_logs` | Who changed a financial status. |
| `fake_gateway_records` | Local simulated provider objects labeled `SIMULATED`. |

Money columns are integer paise. Currency on new payment rows is `INR`. Assignment amounts are copied, not recalculated from the project budget.

## 3. Models and services

Models: `CommissionRule`, `SellerAccount`, `PaymentIntent`, `Payment`, `SellerTransfer`, `TransferAttempt`, `Payout`, `PayoutItem`, `Refund`, `Dispute`, `TransferReversal`, `LedgerPosting`, `LedgerEntry`, `WebhookEvent`, `PaymentAuditLog`, `FakeGatewayRecord`.

Services:

- `SellerAccountService` creates a local onboarding record. A seller cannot mark the account active. A finance administrator can record a simulated verification result while the provider is `fake`.
- `CommissionRuleService` records a version. Checkout stays blocked while the active rule has no rate.
- `CheckoutService` authorizes the hiring side, checks eligibility, and opens a simulated checkout.
- `PaymentStateService` is the only writer of payment status. Capture happens only after a provider fetch matches amount and currency.
- `TransferService` creates a hold, fetches an unknown attempt before retry, and releases a hold only when a release rule is configured.
- `PayoutService` groups released transfers for one seller after a simulated settlement fetch.
- `RefundService` and `DisputeService` run simulated refunds and disputes and post the ledger.
- `LedgerService` is the only writer of ledger postings.
- `WebhookService` verifies the signature, stores the event, and processes it idempotently.

Checkout rejects USD assignments, invalid paise amounts, missing payer or payee, snapshot mismatches, cancelled assignments, inactive sellers, and a missing commission rate.

## 4. State machines

Payment intent: `open` → `closed`, `failed`, or `expired`.

Payment: `captured` → `partially_refunded` → `refunded`, and `captured` or `partially_refunded` → `disputed` → `captured` or `refunded`.

Seller transfer: `hold_pending` → `held` → `released`. A timeout marks the attempt `unknown` and the transfer `failed` until a fetch resolves it. A refund can move a transfer to `reversed` or `partially_reversed`.

Transfer attempt: `submitted` → `confirmed`, `failed`, or `unknown`. `unknown` must be fetched before another attempt.

Payout: `pending` → `settled` or `failed`. Settlement lives on the payout. The simulated path records `settled` only after a fetch.

## 5. Ledger accounts

| Account | Normal side |
| --- | --- |
| `gateway_clearing` | Debit |
| `seller_payable` | Credit |
| `platform_commission` | Credit |
| `gateway_fee_expense` | Debit |
| `gateway_tax_expense` | Debit |
| `dispute_clearing` | Debit |
| `seller_settled` | Memorandum pair on payout |

Supported postings: capture, gateway fee, refund, dispute hold, dispute win, payout, and reversal. Every posting must balance in INR paise. Posted rows cannot be updated or deleted. A correction inserts a reversing posting.

Gateway fee posting stays blocked unless a fee bearer is explicitly supplied. No fee bearer is configured. Capture does not invent a gateway fee.

The hypothetical test rule uses 1000 basis points only inside PHPUnit. That is not a RebbaStudio commission rate. The local database has no commission rule.

## 6. Fake adapter

`FakePaymentGateway` creates `SIM-ORDER`, `SIM-PAY`, `SIM-TR`, `SIM-RF`, and `SIM-PO` references. It can simulate capture, failure, timeout, and delayed availability. It never opens a network connection.

`PAYMENT_PROVIDER` defaults to `fake`. Any other provider name fails closed because no live adapter is registered.

Webhook signatures use HMAC-SHA256 when `PAYMENT_WEBHOOK_SECRET` is set. An empty secret uses `ClosedWebhookSignatureVerifier` and rejects every webhook. The test suite uses a test-only secret. That value is not a gateway credential.

Simulated rows are labeled `SIMULATED`.

## 7. Authorization

| Action | Seller | Hiring side | Platform admin | Finance admin |
| --- | --- | --- | --- | --- |
| Start seller onboarding | Own freelancer or managed team | No | No | Simulated verification only |
| Start checkout | No | Yes | No | No, unless also the hiring manager |
| Read payment status | Yes, if they can view the assignment | Yes | No | Yes |
| Mark captured from the browser | No | No | No | No |
| Request a simulated refund | No | Yes | No | Yes |
| Open a dispute | Yes | Yes | No | Yes |
| Set dispute outcome, retry, release, settle, record a commission rule | No | No | No | Yes |
| Edit or delete a ledger posting | No | No | No | No |

Filament payment and ledger resources are list-only. Create, edit, delete, and bulk delete are denied. A platform administrator without `finance_admin` cannot view those resources.

## 8. Migration details

`php artisan migrate --force` was run on the local SQLite database. The migration only creates new tables. It does not alter assignment amounts or currencies.

Assignment rows after migration:

| id | agreed_budget | currency | status |
| --- | --- | --- | --- |
| 1 | 1200000 | USD | active |
| 2 | 1200000 | USD | completed |
| 3 | 150000 | USD | active |
| 4 | 640000 | USD | active |
| 5 | 9500000 | INR | active |

Those values match the pre-migration snapshot.

## 9. Test results

- `php artisan test`: **67 passed, 517 assertions**, 10.29s.
- `PaymentFoundationTest`: 11 tests covering seller types, checkout eligibility, USD rejection, snapshot mismatch, duplicate checkout, fake success and failure, timeout retry, duplicate and delayed webhooks, balanced and immutable ledger postings, refund and dispute simulation, unauthorized access, finance permissions, grouped payout, and checkout blocked without a commission rate.
- `php artisan route:list` shows checkout, payment read, refund, dispute, seller, finance, webhook, and the blocked capture route. Filament exposes `admin/payments` as an index only.
- `npx vue-tsc --noEmit`: exit 0.
- `npm run build`: succeeded.

The Vue application was not changed in this phase.

## 10. Remaining limitations

- No live gateway adapter exists.
- No commission rate is configured in the application database.
- Fee bearer and release rule are unset, so fee posting and hold release stay blocked outside tests that set a temporary test rule.
- Seller onboarding does not collect or send KYC. Simulated activation is a finance action on the fake provider only.
- Webhook recovery is implemented as `WebhookService::retryFailed`. A scheduled command is not registered.
- Filament does not include a payout or seller editor. Finance actions go through the API services.
- A direct SQL write can still change stored rows. Checkout and capture re-check the snapshot and the fetched amount.
- Real capture, real payouts, and production webhook secrets remain out of scope.

## 11. Confirmation

No Razorpay or Cashfree call was made. No real money moved. No gateway credential was added. No KYC document was stored. No commission rate was written to the local database. No historical assignment was deleted or rewritten.
