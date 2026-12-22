# Phase 7.2 — Payment Architecture Design

Date: 21 December 2026

This document designs the INR payment architecture for RebbaStudio. It does not change application code, add migrations, create gateway accounts, or move money. No commission rate, gateway fee, credential, or merchant approval is assumed. Where a provider publishes a figure, that figure is quoted as the provider's documentation and is not a RebbaStudio contract rate.

## 1. Scope

Phase 7.1 already freezes the commercial agreement on the assignment:

- payer user and hiring organization
- payee user, optional payee organization, and payee type (`freelancer` or `team`)
- agreed amount in integer minor units
- ISO 4217 currency
- acceptance time
- agreed terms and names
- snapshot version 1

That snapshot is the only amount and currency a future checkout may charge. The project budget, a later proposal edit, and any amount sent by the browser are not prices.

New marketplace work is INR. Historical USD assignments keep their original currency and are not payable through this checkout. This design does not convert them.

Option B remains the business model: a hiring studio pays inside RebbaStudio, the platform records its commission, and the freelancer or team is settled through a marketplace product. A plain Razorpay Checkout or Cashfree Payment Gateway order only collects into the platform merchant account. It does not onboard sellers or settle them. The candidates are Razorpay Route and Cashfree Easy Split.

Assignment status stays a delivery status. Acceptance does not mean paid. Completion does not mean paid. A verified gateway capture is the only event that can mark a payment captured.

## 2. What already exists

The current application can register a freelancer, team, studio, or production company, publish a project, accept one proposal, create one assignment, exchange a deliverable, complete the assignment, and store a review. It has Filament for administrators and Sanctum for the API.

It does not have seller onboarding, a finance role, a payment intent, a webhook endpoint, a ledger, a refund, a dispute, an invoice, or a payout record. Filament can still change assignment status. It cannot edit the commercial snapshot fields. There is no administrator in the local database, and there are no gateway secrets in the repository.

Money in the application is already integer minor units. `Money` rejects fractional amounts. API responses use whole rupees. The payment design keeps that rule. Gateway adapters convert at the boundary. Razorpay amounts are in paise. Cashfree order samples use decimal rupees. The adapter may format paise as a decimal string for Cashfree. It must not add, subtract, or round with floating-point arithmetic, and it must store the integer paise value RebbaStudio sent.

## 3. Provider comparison

Sources reviewed on 21 December 2026:

- Razorpay Route integration guide, linked accounts, transfer methods, settlement schedule, FAQs, refund and reversal API, and Route webhooks: `https://razorpay.com/docs/payments/route/`
- Cashfree Easy Split overview, vendor add, vendor KYC, split-after-payment guide, FAQ, and settlement webhooks: `https://www.cashfree.com/docs/payments/split/`

Neither product was called. No sandbox key was created. Merchant approval was not requested.

| Topic | Razorpay Route | Cashfree Easy Split |
| --- | --- | --- |
| Marketplace role | Linked Accounts receive part of a captured INR payment. The platform keeps the rest. | Vendors receive a split of a marketplace collection. The platform keeps the unsplit share. |
| Eligibility | Route must be enabled on the Razorpay account. Transfers on orders are INR only. International currency transfers are documented as unavailable. | Easy Split sits on Payment Gateway, Payment Links, or Subscriptions. Production enablement is through the account manager or a support request. Sandbox can be enabled by the merchant through the Enable Easy Split API. |
| Freelancer onboarding | An individual Linked Account. The integration-guide KYC table marks owner or signatory PAN and a bank account as required for an individual, and business PAN and GST as not applicable. | An individual vendor. Documented KYC is PAN plus one address proof (Aadhaar, driving licence, passport, or voter ID). A GSTIN is not required for an individual. |
| Team or studio onboarding | A business Linked Account. Public, private, LLP, partnership, trust, NGO, society, and educational categories are listed. Business PAN and GST are marked required for those registered business types. A bank account is required. | A business vendor. Documented KYC is business PAN and CIN. A GSTIN is required only when settlements to one PAN, or across a merchant's vendors, exceed ₹20 lakh in twelve months. |
| Bank check | New Linked Accounts are penny-tested. Transfers are allowed after `activated`. `verification_pending` and `verification_failed` cannot receive transfers. A new Linked Account also has a documented 24-hour cooling period before transfers. | Vendor states include bank validation, beneficiary creation, KYC review, active, on hold, and blocked. Bank or UPI verification is available and the vendor-add page says that verification is chargeable. The charge is not stated as a number. |
| Dashboard for the seller | Optional Linked Account dashboard for refunds, reversals, settlements, and profile. | Optional vendor dashboard. |
| INR collection | Standard Razorpay order and capture, then Route for the split. | Cashfree order in `order_currency: INR`, then Easy Split. |
| When the split is defined | Three documented methods: transfers attached to order creation, transfers created from an already captured payment, or direct transfers from platform balance. Direct transfer is an on-demand feature that support must enable. Order-level transfers are created automatically once the order is paid. | Two documented methods: splits on the order at creation, or Split After Payment once the payment has succeeded. The split can be an amount or a percentage. |
| Hold before the seller is paid | A transfer can be put on hold indefinitely, or until a timestamp. After release, the Linked Account schedule applies. The schedule page says a Linked Account schedule is, by default, the parent schedule and cannot be shorter than it. Support changes that schedule. | Deferred settlement is documented up to 45 days from the transaction date. The FAQ says the limit cannot be extended. If the split is not made inside the configured window, the amount settles to the merchant, not the vendor. |
| Platform commission | The platform transfers less than the captured amount. The remainder stays on the platform account. The client does not send the commission. | The platform sends the vendor amount or percentage. The remainder is the merchant share. Cashfree's own settlement payload can also report `merchant_vendor_commission`. That name is the vendor share in their sample, not RebbaStudio's fee. |
| Gateway fees | The Route FAQ describes two fees, both taken from the platform balance under the account's pricing plan, plus GST: a payment-gateway fee on the full payment, and a transfer fee on the amount transferred to each Linked Account. No percentage is published on that FAQ. The transfer page says the transferable amount must be reduced by fees and tax. A transfer total that exceeds the captured payment is rejected. | The Easy Split FAQ says Easy Split costs 0.2% per split in addition to standard payment-gateway charges. That is Cashfree's published FAQ figure. It is not a quote to RebbaStudio and was not confirmed on an agreement. Settlement responses also return `pg_service_charge`, `pg_service_tax`, `split_service_charge`, and `split_service_tax` as actual charged amounts. |
| Settlement timeline | The Linked Account page says Linked Account settlements take 2 working days, regardless of the parent schedule. The schedule page says the default follows the parent schedule, can only be equal or longer, and is changed by support. VPA settlement is documented as a separate instant path, up to ₹1 lakh per transfer, and test-mode API keys cannot create a VPA settlement account. These statements need to be reconciled on the live account. | The vendor schedule is chosen when the vendor is created. Documented modes are instant, standard, and on-demand. A sample API response for schedule id 2 says "T+2 settlement at 11:00 AM". That is an example, not a universal cycle. |
| Refunds | The refund is deducted from the platform balance. `reverse_all` can pull back the Linked Account transfer on a full refund, or on a partial refund when only one Linked Account was paid. A partial refund across multiple accounts needs a separate reversal. A transfer cannot be requested after a refund has been initiated. Transfer status can become `reversed` or `partially_reversed`. | A refund before the split is taken from the merchant side. A refund after the split debits the merchant and vendor shares, including a still-deferred vendor share. The FAQ's default is proportional to the vendor split. The merchant can instead send `refund_splits`. A short vendor balance is adjusted before the refund. Refunds are documented as available for six months after the successful transaction. |
| Disputes | Not given a Route-specific case model in the pages reviewed. A dispute must be a RebbaStudio case plus the gateway's chargeback process. | The FAQ says a disputed amount is withheld from the merchant balance, not the vendor balance, and that the 45-day window is not extended for a dispute. |
| Webhooks | Route events include `transfer.processed`, `transfer.failed`, `settlement.processed`, and Linked Account review events (`product.route.under_review`, `product.route.needs_clarification`, `product.route.activated`, plus VPA account events). Payment capture still needs the payment webhooks. Signature is HMAC-SHA256 of the raw body, sent in `X-Razorpay-Signature`, using the webhook secret. | Payment webhooks plus `VENDOR_SETTLEMENT_INITIATED`, `VENDOR_SETTLEMENT_SUCCESS`, `VENDOR_SETTLEMENT_FAILED`, and `VENDOR_SETTLEMENT_REVERSED`. Vendor status webhooks cover onboarding. Signature is Base64 HMAC-SHA256 of the timestamp plus the raw body, compared with `x-webhook-signature`. |
| Payout tracking | Transfer status (`created`, `pending`, `processed`, `failed`, `reversed`, `partially_reversed`) and settlement status (`pending`, `on_hold`, `settled`), with a settlement id that can be expanded on the transfer. | Vendor settlement id, status, UTR, amount settled, service charge, and service tax on the settlement webhook and the settlement-details API. |
| Reconciliation | Fetch the payment, its transfers, and the recipient settlement from the API. Compare paise, currency, order id, and payment id with the local rows. | Fetch order payments, refunds, and settlements. Compare the order id, payment id, vendor id, and the integer amount RebbaStudio originally sent. |
| Sandbox | Razorpay test mode exists. Bank-account Linked Accounts are documented as usable with test keys. VPA settlement accounts are documented as live-key only. Webhook validation tools are documented. A Route-specific self-serve enablement API was not found in this review. | Sandbox host `sandbox.cashfree.com`. Enable Easy Split in sandbox without a ticket. The API reference documents a simulate-vendor-settlement call that moves a settlement to initiated, success, or failed and sends the webhook. |

### Recommendation

Prefer Razorpay Route for the first INR marketplace, and keep Cashfree Easy Split as the adapter alternative.

The deciding product difference is the hold. A VFX assignment is accepted before the work is delivered, and delivery can take longer than 45 days. Route documents an indefinite hold on a transfer that has already reserved the seller's share. Cashfree documents a 45-day deferred window, after which an unsplit amount settles to the merchant rather than the vendor. That cap is a poor fit for long productions unless the business accepts a later, separate vendor payout.

Route is still not approved, priced, or enabled. Implementation must not start against production until Razorpay confirms all of the following on this merchant account:

- Route is enabled.
- Transfers from a captured payment can be created on hold.
- The hold survives until RebbaStudio releases it, including jobs longer than 45 days.
- The parent settlement cycle does not move the same funds to the platform bank before the held transfer can be released.
- Individual freelancers and registered teams are both acceptable Linked Account types.
- The payment-gateway fee and the transfer fee are stated in the agreement.

If Route is refused, or the hold does not actually reserve funds, stop and reassess Cashfree. Do not silently fall back to a plain checkout that leaves sellers unpaid. Do not attach the split at order creation in either product. That path pays the seller as soon as the customer payment succeeds and removes the delivery hold.

## 4. Recommended architecture

One gateway adapter sits behind the payment services. The first implementation is Razorpay Route. The Cashfree adapter implements the same interface and is not built until Route is rejected. Secrets, webhook secrets, and key ids stay in server environment variables. The Vue app receives only a checkout session or order id that the server created.

```text
Assignment snapshot (INR, paise, payer, payee)
        |
        v
Seller account must be active for that payee
        |
        v
Payment intent  ----  gateway order for the snapshot amount
        |
        v
Studio pays in the gateway checkout
        |
        v
Browser return is a hint
        |
        v
Server verifies the signature and fetches the payment
        |
        v
Verified webhook is the committing event
        |
        v
Ledger posts capture
        |
        v
Seller transfer is created on hold for the payable share
        |
        v
Release hold only after the release rule and no open dispute
        |
        v
Settlement webhook records the payout and UTR
```

The assignment row is not updated to `paid`. A read model may say the assignment has a captured payment. That value is derived from payment rows.

### Release rule to confirm before coding

The recommended rule is:

1. The studio may start checkout while the assignment is `active` or `completed`.
2. Capture may happen before delivery.
3. The seller transfer is created on hold immediately after verified capture, so the seller's share is reserved.
4. The hold is released only when a deliverable on that assignment is `accepted`, the assignment is not cancelled, and no dispute is open.
5. Cancelling the assignment before release reverses the held transfer and refunds the studio, subject to the refund rules below.
6. Completing the assignment does not itself release money. Deliverable acceptance is the release signal, because completion already requires an accepted deliverable.

This is a business rule, not a gateway default. If the business instead wants the seller paid at acceptance, the same tables support an immediate release. That choice must be written down before implementation. It must not be inferred from the code.

### Parties

| Role | Existing record | Payment identity |
| --- | --- | --- |
| Payer | `assignments.payer_user_id` and `assignments.organization_id` | The customer on the gateway order. The organization is the billing party when it is present. The user remains the authenticated actor. |
| Payee, freelancer | `assignee_user_id` with `payee_type = freelancer` | One seller account for that user. |
| Payee, team | `payee_organization_id` with `payee_type = team` | One seller account for that organization. The member who submits KYC is a representative, not a second payee. |
| Platform | The RebbaStudio merchant account | No seller account. Commission and unallocated gateway fees stay here. |

An admin who accepts a proposal is not the payer. Phase 7.1 already stores the project owner as `payer_user_id`. Checkout uses that snapshot.

### Currency gate

Checkout is rejected unless `assignments.currency` is `INR` and `agreed_budget` is at least 1. Historical USD rows stay unchanged. A client cannot send `currency: INR` to reinterpret them.

## 5. Payment state machine

Payment status and transfer status are separate. A payment can be captured while the seller transfer is still on hold.

### Payment

```text
draft -> pending -> authorized -> captured -> partially_refunded -> refunded
                 \-> failed
                 \-> expired
captured -> disputed
disputed -> captured          (dispute won, funds kept)
disputed -> refunded          (dispute lost, after the gateway result)
```

| Status | Meaning | Who may set it |
| --- | --- | --- |
| `draft` | Local intent created. No gateway order yet. | Server, inside the checkout transaction. |
| `pending` | Gateway order exists. The studio has not finished paying. | Server, after the gateway accepts the order. |
| `authorized` | Gateway says the payment is authorized and not captured. Used only if the chosen capture mode authorizes first. | Verified webhook or verified payment fetch. |
| `captured` | Gateway has captured the snapshot amount in INR. | Verified webhook, confirmed by fetching the payment. |
| `failed` | Gateway reports failure, or the order expires unpaid. | Verified webhook or order expiry. |
| `expired` | The local intent passed its expiry with no capture. | Server job, after confirming the gateway order is unpaid. |
| `partially_refunded` | A verified refund is less than the captured amount. | Verified refund webhook. |
| `refunded` | Verified refunds cover the captured amount. | Verified refund webhook. |
| `disputed` | A gateway dispute or a marketplace case has frozen the payment. | Verified dispute webhook, or a finance admin opening a case. |

There is no transition from `pending` to `captured` because the browser said success.

An assignment may have many failed or expired intents. It may have only one intent in `draft`, `pending`, `authorized`, or `captured` at a time. A new intent after `refunded` is a new decision and needs an explicit business rule. Until that rule exists, a fully refunded assignment cannot be charged again.

### Seller transfer

```text
not_created -> held -> released -> processed -> settled
                   \-> reversed
    held -> release_failed
    processed -> failed
    settled -> reversed
```

`held` means the gateway has accepted a transfer with settlement on hold. `released` means RebbaStudio asked the gateway to lift the hold. `processed` means the gateway accepted the transfer for settlement. `settled` means the settlement webhook or settlement fetch shows the funds were sent to the seller bank, with a UTR when the gateway provides one. `reversed` is a new fact. It does not delete the original transfer row.

### Seller account

```text
not_started -> submitted -> under_review -> active
                         \-> needs_clarification -> submitted
under_review -> rejected
active -> suspended
```

Local names are the RebbaStudio set. The gateway's own status is stored beside them. Checkout and transfer both require `active`. A suspended seller can still receive a refund reversal. They cannot receive a new transfer.

## 6. Database design

These tables are proposed. They are not created by this phase. Add them later with forward-only migrations. Do not rewrite assignment commercial columns. Do not delete historical rows.

Money columns are unsigned integers in minor units, with a `char(3)` currency on every money row. For this marketplace the currency value is `INR`. A check constraint should reject any other currency on new payment rows.

### 6.1 `commission_rules`

Versioned platform commission. The table can exist before any rate is chosen. Checkout is unavailable while no rule is active. The application must not insert a rate by itself.

| Column | Notes |
| --- | --- |
| `id` | Primary key. |
| `version` | Unique increasing integer. |
| `currency` | `INR`. |
| `basis` | `percentage_of_agreed_amount` or a later basis the business defines. |
| `rate_bps` | Basis points, integer. 100 basis points is 1%. Empty until the business sets it. |
| `effective_from` | Inclusive. |
| `effective_to` | Null while current. |
| `created_by` | Finance admin user id. |

Corrections are a new version. Old versions stay.

### 6.2 `seller_accounts`

One row per payee identity and gateway.

| Column | Notes |
| --- | --- |
| `id` | Primary key. |
| `gateway` | `razorpay_route` or, later, `cashfree_easy_split`. |
| `payee_type` | `freelancer` or `team`. |
| `user_id` | Required for a freelancer. The representative for a team. |
| `organization_id` | Null for a freelancer. Required for a team. |
| `gateway_account_id` | Linked Account id or vendor id. |
| `status` | Local status from section 5. |
| `gateway_status` | Provider status, stored as text. |
| `bank_last4` | Display only. Not the full account number. |
| `kyc_submitted_at`, `activated_at`, `suspended_at` | Timestamps. |

Unique active account on (`gateway`, `user_id`) for freelancers and (`gateway`, `organization_id`) for teams.

RebbaStudio does not store PAN, Aadhaar, full bank account numbers, or document images. Those go to the gateway. The local row stores the gateway reference and status. If a document must be relayed, it is streamed to the gateway and not written to the media disk.

### 6.3 `payment_intents`

One checkout attempt.

| Column | Notes |
| --- | --- |
| `id` | Primary key. |
| `assignment_id` | Foreign key. |
| `snapshot_version` | Copied from the assignment. |
| `payer_user_id`, `payer_organization_id` | Copied from the snapshot. |
| `payee_user_id`, `payee_organization_id`, `payee_type` | Copied from the snapshot. |
| `seller_account_id` | The active seller account used. |
| `commission_rule_id` | The rule in force when the intent was created. |
| `currency` | `INR`. |
| `agreed_amount_minor` | Copied from `assignments.agreed_budget`. |
| `commission_minor` | Calculated once, from the rule and the agreed amount. |
| `seller_payable_minor` | `agreed_amount_minor - commission_minor`. |
| `idempotency_key` | Unique. Supplied by the client or generated by the server. |
| `gateway` | Provider name. |
| `gateway_order_id` | Unique when present. |
| `status` | Payment state. |
| `expires_at` | Order expiry. |

The intent copies the commercial identity. Later assignment edits are already blocked, and the intent would still keep its own copy if that guard were bypassed.

`commission_minor` is calculated with integer arithmetic:

```text
commission_minor = agreed_amount_minor * rate_bps / 10000
```

The remainder stays on `seller_payable_minor`. Rounding dust stays with the seller, because the division remainder is not taken from the seller. This formula is not a rate. It runs only after a real `rate_bps` exists.

Gateway fees are not subtracted in this formula. They are recorded when the gateway reports them. Whether the platform or the seller bears those fees is an open business decision in section 19. Until that decision, the seller payable is the agreed amount minus platform commission only, and a transfer is refused if the gateway says the transferable balance is smaller than `seller_payable_minor`. The payment stays captured. It is not silently reduced.

### 6.4 `gateway_payments`

The gateway payment against an intent. Unique on (`gateway`, `gateway_payment_id`).

Columns include intent id, status, amount minor, currency, method, fee minor, tax minor, captured_at, and the raw verified payload reference. Fee and tax are null until the gateway reports them. They are not estimated.

### 6.5 `payment_transfers`

The seller transfer created from a captured payment.

Columns include payment id, seller account id, gateway transfer id, amount minor, currency, status, hold flag, hold_until, released_at, settled_at, settlement id, and UTR. Unique on (`gateway`, `gateway_transfer_id`).

The platform commission is the absence of a transfer for that share, plus a ledger entry. It is not a second transfer to a platform Linked Account unless the gateway later requires one.

### 6.6 `refunds`

Append-only. Unique on (`gateway`, `gateway_refund_id`) and on the local idempotency key.

Columns include payment id, amount minor, currency, reason, requested_by, status (`requested`, `pending`, `processed`, `failed`), gateway refund id, and ARN when provided. The original payment row is not edited except for its status, which moves forward under the state machine.

### 6.7 `transfer_reversals`

Append-only recovery of a seller transfer. Columns include transfer id, refund id when the reversal belongs to a refund, amount minor, gateway reversal id, and status.

### 6.8 `disputes`

One open case per payment. Columns include assignment id, payment id, opened_by (`studio`, `seller`, `admin`, or `gateway`), gateway dispute id when the provider opened it, reason, status (`open`, `evidence_requested`, `under_review`, `won`, `lost`, `closed`), and resolution note.

Evidence files, if added later, use the existing private media rules. They are not public.

### 6.9 `ledger_entries`

Append-only double entry. Application code has no update or delete path.

| Column | Notes |
| --- | --- |
| `id` | Primary key. |
| `posted_at` | Server time. |
| `currency` | `INR`. |
| `amount_minor` | Signed integer. Debits and credits of one posting sum to zero. |
| `account` | `buyer_payment`, `platform_commission`, `seller_payable`, `seller_settled`, `gateway_fee`, `gateway_tax`, `refund`, `dispute_hold`. |
| `payment_id`, `transfer_id`, `refund_id`, `dispute_id` | Nullable references. |
| `idempotency_key` | Unique per posting. |

A capture posts buyer payment and the two liabilities, commission and seller payable. A settlement moves seller payable to seller settled. A refund posts the reverse of the refunded portion. A fee posts only when the gateway amount is known.

### 6.10 `webhook_events`

Unique on (`gateway`, `event_id`). Columns include received_at, signature valid flag, event type, payload hash, processing status (`received`, `processed`, `ignored`, `failed`), and the error text for a failed attempt. The raw body is retained long enough to replay a failed event, then handled under the retention decision in section 19. Invalid signatures are stored as rejected receipts without applying money changes, if storage of an invalid body is acceptable to counsel. Otherwise only the hash, timestamp, and source IP are stored.

### 6.11 `financial_audit_logs`

Append-only. Every state change records actor type (`system`, `user`, `gateway`), actor id when there is one, entity type, entity id, from status, to status, reason, and request id. Gateway events use the webhook event id as the actor reference.

### 6.12 `invoices`

Designed, not tax-calculated. A sequential invoice number is allocated inside a transaction and never reused. One invoice can reference a captured payment. Lines copy the agreed amount, commission, and seller payable in paise. GST treatment is unresolved, so the invoice design stops at a commercial receipt until counsel and the accountant define tax invoices.

### 6.13 What is deliberately not a column

- `assignments.paid_at` is not added.
- `assignments.agreed_budget` is not updated when a rule, fee, or refund changes.
- Commission is not written into `commercial_terms`. Phase 7.1 locked that JSON. A later amendment is a new snapshot version, which this phase does not implement.
- Gateway secrets are not columns.

## 7. Checkout workflow

1. The authenticated user must manage the assignment's project. The payee cannot start checkout. An unrelated user receives 403.
2. The server loads the assignment and rejects anything other than INR with a positive agreed amount.
3. The server loads the seller account for the snapshotted payee. Status must be `active`. A freelancer account cannot be swapped for a team account at checkout.
4. The server loads the single active commission rule. If none exists, checkout returns 409. The rate is not accepted from the request.
5. The request may include an idempotency key. A repeated key returns the original intent. A different key, while an intent is still open, returns 409 rather than creating a second order.
6. Inside a transaction the server inserts the intent with the copied snapshot, the rule id, and the integer commission. It then calls the gateway. The gateway order amount is the agreed amount, in INR, with no transfers and no vendor splits attached.
7. The order notes or tags carry the assignment id, intent id, and snapshot version. Those tags are hints. The server still binds the gateway order id on the intent row.
8. The response to Vue contains the gateway key id that is already public, the order id, and the amount the server created. It does not contain the key secret or the webhook secret.
9. Vue opens checkout. It does not post a paid status.
10. The browser return calls `POST /api/v1/payments/{intent}/confirm` with the gateway's checkout reference. The server verifies the signature, fetches the payment, and checks amount, currency, order id, and intent id. A match moves the local payment as far as the fetch result allows. A mismatch is logged and does not capture.
11. The webhook remains the committing event. If the browser never returns, the webhook still captures. If the webhook arrives first, the confirm call finds the payment already captured and returns that state.

The amount in the confirm body is ignored.

## 8. Webhook processing

The webhook route is public, unauthenticated, and excluded from CSRF. It is rate-limited. It reads the raw body before any JSON parsing.

1. Verify the signature with the provider algorithm in section 3. Compare in constant time. Reject a missing, stale, or invalid signature with 400. Do not change money rows.
2. Read the provider event id. Insert `webhook_events` with a unique constraint. A duplicate insert returns 200 and stops.
3. Dispatch a queue job after the insert commits. The HTTP handler does not perform the gateway side effect inline if the queue is available. The job must be idempotent because the provider will retry.
4. The job locks the payment or transfer row, fetches the gateway object when the event alone is not sufficient, and applies one allowed transition.
5. Ledger postings use an idempotency key of gateway, event id, and account. A replay cannot post twice.
6. A processed event is acknowledged with 200. A temporary database failure returns 500 so the provider retries. A permanent mismatch (wrong amount or unknown order) is stored as `failed` and acknowledged only after it is recorded, so retries do not create a new case on every delivery. The finance dashboard shows failed events.
7. Processing order can be wrong. A settlement event that arrives before the local transfer row exists is stored and retried. It does not create a transfer from the webhook alone.

Razorpay payment-checkout confirmation, when used, verifies HMAC of `order_id|payment_id` with the API secret and the order id already stored on the intent. Cashfree confirmation fetches the order payment and checks the verified webhook. In both cases the browser payload is not authority.

## 9. Idempotency

| Action | Key | Duplicate behavior |
| --- | --- | --- |
| Start checkout | Client idempotency key, and one open intent per assignment | Return the original intent. |
| Gateway order | `gateway_order_id` unique | Do not create a second local intent for the same order. |
| Gateway payment | `gateway_payment_id` unique | Update the existing payment. |
| Webhook | (`gateway`, `event_id`) unique | Acknowledge and stop. |
| Ledger posting | Posting idempotency key unique | Skip the insert. |
| Refund request | Client or admin idempotency key unique | Return the original refund. |
| Transfer release | One release request per transfer | A repeat returns the current transfer. |

Database unique keys are the guarantee. In-memory locks are not.

## 10. Commission ledger

Commission is a stored rule version, snapshotted onto the intent, then posted as ledger lines. It is not a constant in PHP or Vue.

On verified capture the ledger posts:

- debit `buyer_payment` for the captured paise
- credit `platform_commission` for `commission_minor`
- credit `seller_payable` for `seller_payable_minor`

When the gateway later reports a fee and tax, post those as their own lines against `buyer_payment` or against the platform, according to the fee-bearer decision. Do not recompute commission.

A mistake in a rule is corrected by a new rule version for future intents. An intent already created keeps its rule. A wrong posting is corrected by a reversing entry and a new entry, with an audit reason. Rows are not updated in place.

The seller never submits a commission. The studio never submits one. Filament does not edit `commission_minor` on an intent.

## 11. Refund workflow

A refund is allowed for the payer's project manager or a finance admin. The seller cannot refund the studio. An ordinary admin who is not in the finance role cannot refund, even though today's admin can manage every project. That separation is part of this design.

Rules:

- The payment must be `captured`, `partially_refunded`, or `disputed` under a written dispute outcome.
- The requested amount is a positive integer in paise, not greater than captured minus refunds already `processed` or `pending`.
- The request amount is checked on the server. The remaining balance is calculated from refund rows, not from a client-supplied remainder.
- If a seller transfer is still `held`, the server reverses that hold before, or in the same gateway call as, the refund. Route's documented constraint is that a new transfer cannot be requested after a refund starts, so the reversal is ordered first.
- If the transfer is already `settled`, the server requests a reversal and does not tell the studio the refund succeeded until the gateway says the refund is processed. A failed reversal leaves the refund `failed` and the ledger unchanged. The platform may still owe the studio. That case is an operational item, not an automatic second charge.
- The refund row is inserted as `requested` before the gateway call. The gateway refund id is saved. The webhook moves it to `processed` or `failed`.
- The ledger reversal is posted only from the processed webhook, for the processed amount.
- Partial refunds reduce seller payable and platform commission in the same proportion as the original split, using integer arithmetic, unless the finance admin records a different allocation. The default proportion is a formula, not a rate. Any other allocation is an explicit audited decision.
- A full refund moves the payment to `refunded` and does not delete the capture lines.

Cancellation of an assignment is not itself a refund. Cancellation may open a refund request. The money moves only through the refund path.

## 12. Dispute workflow

A dispute can be opened by the studio, the seller, or a finance admin, and it can be opened by a gateway notice. One open dispute per payment.

While a dispute is `open`, `evidence_requested`, or `under_review`:

- the seller hold is not released
- a new transfer is not created
- payout status is not edited by a user
- a second checkout is not started

The seller and the studio can submit evidence. They cannot set the outcome. A finance admin records `won`, `lost`, or `closed` only after the gateway result, when the gateway owns the case. A marketplace-only dispute can be closed by a finance admin with a reason. Closing it does not refund by itself. A refund is a separate action.

If the gateway withholds funds, post a `dispute_hold` ledger entry for the withheld amount the gateway reports. Release or refund that hold from the later gateway event. Cashfree's documented behavior withholds the dispute from the merchant balance and does not pause the vendor cycle. If that is the live behavior, RebbaStudio must still refuse to release a local hold, and it must be ready for the gateway to settle the vendor anyway. That gap is an unresolved question, not a promise that the vendor is stopped.

## 13. Seller payout tracking

The seller sees their own transfers: amount, currency, hold state, settlement status, and UTR. They do not see other sellers. They cannot mark a transfer settled, change `seller_payable_minor`, or replace bank details inside RebbaStudio.

A bank change starts a new gateway verification. The local account returns to `under_review` until the gateway reports `active` again. Transfers are blocked during that review. The old gateway account id is kept on the audit log.

Payout states shown to the seller:

| Local state | Display |
| --- | --- |
| No transfer yet, payment captured | Reserved, not sent |
| `held` | Held until delivery is accepted |
| `released` or `processed` | Sent for settlement |
| `settled` | Settled, with UTR |
| `failed` | Settlement failed, visible to finance |
| `reversed` | Reversed |

The studio sees the payment and refund status. The studio does not see the seller's bank details.

## 14. Admin finance dashboard

A new finance permission is required. The existing Filament admin role is not sufficient, because that role can manage every organization.

The dashboard reads:

- captured volume, in INR paise, for a selected period
- platform commission from ledger credits
- seller payable still on hold
- seller payable released but not settled
- settled payouts and failed payouts
- refunds pending and processed
- open disputes
- webhook events in `failed`
- intents stuck in `pending` past expiry

Actions a finance admin may take, each written to the audit log:

- open or resolve a marketplace dispute
- request a refund within the refund rules
- replay a failed webhook from the stored body
- suspend a seller account locally, which blocks new transfers but does not edit history

Actions nobody may take from the dashboard:

- edit an agreed amount, a captured amount, a commission snapshot, or a ledger line
- mark a payment captured without a gateway id
- delete a payment, refund, transfer, or webhook

Reconciliation is a daily job, not a button that rewrites rows. The job fetches gateway payments, transfers, refunds, and settlements for the period and writes a reconciliation report of mismatches. A mismatch creates an audit item. It does not auto-correct money.

## 15. API design

All routes stay under `/api/v1`. Money responses use whole rupees, consistent with the current API. The database keeps paise. Write requests that accept an amount use integer rupees and are converted with `Money::majorToMinor`.

| Method and path | Actor | Behavior |
| --- | --- | --- |
| `POST /api/v1/seller-accounts` | The freelancer, or a manager of the payee organization | Starts onboarding. Returns the local status. Does not accept a payout amount. |
| `GET /api/v1/seller-accounts/me` | That seller | Returns status and bank last4. |
| `POST /api/v1/assignments/{assignment}/checkout` | Project manager | Creates or returns the intent from the snapshot. |
| `POST /api/v1/payments/{intent}/confirm` | Project manager | Verifies the return payload and fetches the payment. |
| `GET /api/v1/assignments/{assignment}/payments` | Project manager or payee | Returns the payment states that party may see. |
| `POST /api/v1/payments/{payment}/refunds` | Project manager or finance admin | Requests a refund. |
| `POST /api/v1/payments/{payment}/disputes` | Studio, seller, or finance admin | Opens a case. |
| `GET /api/v1/finance/summary` | Finance admin | Dashboard totals. |
| `POST /api/v1/webhooks/razorpay` | Gateway | Signature, idempotency, then queue. |

Cashfree would use `POST /api/v1/webhooks/cashfree` behind the same processor interface.

The checkout response must not include a field the client can set called `paid`. The confirm response returns the server status after verification, which may still be `pending` if the gateway has not captured.

Filament finance pages call the same services. They do not write the tables directly.

## 16. Security controls

- The browser cannot set `captured`, `refunded`, `settled`, or paid.
- Confirm verifies the gateway signature and then fetches the payment. Amount, currency, order id, and intent id must match. A mismatch does not capture.
- Webhook signatures are verified on the raw body. Invalid signatures do not move money.
- Webhook event ids are unique. Replays return success without a second ledger posting.
- Checkout ignores client amount, currency, commission, and payee.
- Refunds check the actor and the remaining refundable paise. Sellers cannot refund a studio payment.
- Payout status changes come from verified settlement events or a finance reconciliation entry. A seller PUT cannot settle a payout.
- Ledger and refund rows have no application delete path.
- Commercial snapshot columns remain guarded by the Phase 7.1 model rules.
- Gateway secrets and webhook secrets are environment variables. They are not committed, not returned by the API, and not placed in Vite variables.
- Debug must be off before any payment error can reach a client. That is an existing deployment blocker, not a new feature.
- KYC document numbers are not stored locally.
- Payment pages use the existing Sanctum session. They do not introduce a second token store.
- Finance actions require the finance permission. Project-management permission is not enough to refund or to change a seller account.
- Idempotency and row locks cover two checkout requests and two webhook deliveries. The unique keys cover two app servers.

## 17. Testing plan

Tests use a fake gateway or the provider sandbox. They do not use live keys. No key is committed. PHPUnit continues to use a disposable database.

Automated cases, when implementation starts:

1. Checkout copies `agreed_budget` and `INR`, and ignores a client amount and a client currency.
2. A USD assignment cannot start checkout.
3. A missing or inactive seller account cannot start checkout.
4. A missing commission rule cannot start checkout.
5. Two checkout requests for one assignment create one open intent.
6. An invalid webhook signature does not capture and does not post the ledger.
7. A valid capture webhook posts the ledger once. The same event id posted again does not add lines.
8. A browser confirm with the right signature but the wrong amount does not capture.
9. A browser confirm without a matching fetch result does not mark the assignment paid. The assignment row gains no paid column.
10. Commission paise equal the integer formula for the snapshotted rule. A later rule version does not change the intent.
11. The seller transfer amount equals `seller_payable_minor` and is created on hold. It is not created at order time.
12. The hold is not released before an accepted deliverable.
13. An open dispute blocks release.
14. A seller calling the refund endpoint receives 403.
15. A refund larger than the remaining captured amount is rejected.
16. A processed refund adds reversal lines and leaves the original capture lines in place.
17. A settled webhook records the UTR and does not change the agreed amount.
18. A stranger cannot read the payment. The studio cannot read the seller bank account. The seller cannot read another seller's payout.
19. Financial delete routes do not exist.

Sandbox checks, after a gateway account exists and not before:

- Freelancer onboarding reaches active, and a failed KYC stays unpaid.
- Team onboarding uses the organization, not the representative's personal account.
- A test card or test UPI payment captures the snapshot amount.
- A failed payment leaves the assignment unpaid.
- The provider retries a webhook and the ledger stays single-posted.
- A held transfer does not settle until release.
- A refund before release and a refund after settlement both match the provider's documented fund path.
- Settlement and refund reports match the local ledger for one assignment.

No test in this design initiates a live payment.

## 18. Business onboarding requirements

Before any seller can be paid, the business must complete these outside the codebase:

1. Choose the contracting entity that will hold the merchant account.
2. Apply for Razorpay Route, or for Cashfree Easy Split if Route is refused.
3. Receive written enablement. A dashboard login is not enablement.
4. Receive the fee schedule: payment-gateway fee, transfer or split fee, tax on those fees, and who is billed.
5. Decide the commission rule and its effective date. Enter it as a finance action later. Do not place it in source code.
6. Decide whether the platform or the seller bears the gateway fees.
7. Confirm freelancer KYC and team KYC with the provider, including whether a team without GST can be onboarded.
8. Confirm the hold behavior in section 4 on a sandbox transfer, including a hold longer than 45 days.
9. Publish the payment and refund terms. The current Terms page still says a proposal is not a contract. Counsel needs to review the paid-marketplace terms before live capture.
10. Name at least one finance administrator. The local database currently has no administrator at all.
11. Decide the refund window. Cashfree documents six months as a gateway limit. The marketplace policy can be shorter. It cannot be assumed.
12. Decide invoice and GST treatment for the platform commission and for the seller's service.

Seller onboarding, once a sandbox exists, collects only what that provider requires and sends it to the provider. Freelancers onboard as individuals. Teams onboard as the organization. A team member is not paid into a personal account for a team assignment.

Checkout stays disabled in production until the seller for that assignment is `active`, a commission rule is active, and the finance lead has marked the gateway mode as sandbox or live on purpose.

## 19. Unresolved questions

These block implementation. They are not answered by guessing.

1. Will Razorpay enable Route for this merchant, and will it accept both individual freelancers and VFX teams?
2. What payment-gateway fee and transfer fee will the agreement charge? Cashfree's FAQ publishes 0.2% per split plus payment-gateway charges. That is not this merchant's price.
3. Does Route `on_hold` reserve the seller share until RebbaStudio releases it, even when delivery takes longer than 45 days, and does the parent settlement cycle leave enough balance to release that transfer?
4. If Route cannot hold, is Cashfree's 45-day cap acceptable, and what happens to a production that runs longer?
5. Who bears gateway fees: platform, seller, or a split the accountant defines?
6. What commission rate, basis, and effective date will the business set?
7. Is payment collected at acceptance, at deliverable acceptance, or in milestones? This design recommends capture when the studio pays, with seller release after an accepted deliverable. Milestones need a new snapshot version and are not designed here.
8. What is the marketplace refund window, and who approves a refund after delivery?
9. How are GST invoices issued for commission and for seller services?
10. How long are webhook bodies and KYC references retained?
11. Does a lost gateway dispute pull funds from the seller, the platform, or both? Cashfree's FAQ says the withhold is on the merchant balance.
12. Is a second payment allowed after a full refund?
13. Which settlement timeline applies on the Route account: the "2 working days" Linked Account statement, or the parent schedule?
14. Are penny-test and vendor-verification charges billed per seller, and who pays them?

## 20. What this phase does not do

- No application code was changed.
- No migration was created.
- No payment was created, captured, split, refunded, or settled.
- No commission rate was chosen or stored.
- No gateway credential was created or written.
- Render deployment was not started.
- Historical USD assignments were not converted.
- The assignment snapshot was not given a paid flag.

The next implementation phase can add seller-account records and a disabled checkout skeleton only after a sandbox account exists. It should not capture live funds, and it should not hardcode a commission rate to make the skeleton run.
