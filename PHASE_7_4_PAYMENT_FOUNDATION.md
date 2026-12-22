# Phase 7.4 — Gateway-Independent Payment Foundation

Date: 21 December 2026

Planning only. Application code was not changed. No migration was created. No payment was initiated. No gateway credential was configured. No commission percentage was chosen. Gateway approval is not claimed. The application was not deployed.

The payment integration decision remains **NO-GO**.

This document turns the Phase 7.2 architecture and the Phase 7.3 readiness findings into a foundation that does not depend on Razorpay or Cashfree. A later adapter may call one provider. The records, states, authorization, and ledger stay the same if the provider changes.

## 1. Proposed architecture

The assignment commercial snapshot is the price. Checkout reads `assignments.agreed_budget`, `assignments.currency`, `payer_user_id`, `organization_id`, `assignee_user_id`, `payee_organization_id`, `payee_type`, `snapshot_version`, and `accepted_at`. It does not read the project budget, a client amount, or a later proposal edit.

A payment is allowed only when the snapshot is a new INR agreement:

- `currency` is `INR`
- `agreed_budget` is at least 1
- the linked proposal's `estimated_cost` equals `agreed_budget`
- the linked proposal's `currency` is `INR`
- `payee_type` was stored when the proposal was submitted

`snapshot_version` 1 is not enough. The Phase 7.1 backfill and the column default also set version 1 on older rows. Historical USD amounts stay unchanged and cannot be charged.

```text
Assignment snapshot
        |
        v
Seller account for that payee must be active
        |
        v
Active commission rule, snapshotted onto the payment intent
        |
        v
Gateway adapter creates an order for the snapshot amount
        |
        v
Browser return is ignored as proof
        |
        v
Verified fetch or verified webhook captures the payment
        |
        v
Ledger posts capture
        |
        v
Seller transfer is created on hold
        |
        v
Release only after the release rule
        |
        v
Payout is recorded from the provider settlement
```

Assignment status stays a delivery status. There is no `paid` column on the assignment. A payment summary is derived from payment rows.

The recommended release rule is unchanged from Phase 7.3 and is still a business decision, not a coded fact: the studio may pay while the assignment is `active` or `completed`; the seller transfer is created on hold after verified capture; the hold is released only after a deliverable is `accepted`, the assignment is not `cancelled`, and no dispute is open. Completion does not release money by itself.

One adapter interface sits behind the payment services. The interface names gateway-independent operations: create order, fetch payment, create held transfer, release hold, refund, reverse transfer, and fetch settlement. Razorpay Route is the intended first adapter. Cashfree Easy Split is the fallback. Neither is approved. The adapter is not built in this phase.

## 2. Seller onboarding

### 2.1 Who is the seller

| Payee | Local identity | Who may start onboarding |
| --- | --- | --- |
| Freelancer | `payee_type = freelancer`, seller is `assignee_user_id` | That user, if the account is verified, active, and `can_provide_services` |
| Team | `payee_type = team`, seller is `payee_organization_id` | An owner or admin member of that organization |

The team member who submits the form is a representative. The payable identity is the organization. A freelancer must not be paid into a team account, and a team assignment must not be paid into the representative's personal account.

`assignments.organization_id` is the hiring organization. It is not the seller.

### 2.2 What RebbaStudio stores

Users currently have a display name and email. Organizations have a display name, type, location, website, and about text. Neither record has a phone number, PAN, GSTIN, CIN, registered address, or bank account. `commercial_terms` stores display names from acceptance. Those names are not KYC names.

Onboarding collects only what the chosen provider requires, and sends it to the provider. RebbaStudio stores:

- local seller id
- payee type and the user id or organization id
- provider name
- provider account reference
- local verification status
- provider status text
- bank last four digits, if the provider returns them
- the representative user id
- submitted, activated, and suspended timestamps

RebbaStudio does not store PAN, Aadhaar, address-proof images, full bank account numbers, or IFSC. If a document must be relayed, it is streamed to the provider and not written to the media disk. Storing those documents locally requires a later legal decision. It is not part of this foundation.

A phone number is required by both providers' public onboarding flows and is missing from the current user table. The onboarding request may collect it and send it to the provider. Whether RebbaStudio also keeps the phone is a business decision. The default in this design is to send it and not keep it, unless operations need it for support.

### 2.3 Verification status

Local status is the status RebbaStudio enforces. Provider status is stored beside it and is not shown as a payment permission.

```text
not_started -> submitted -> under_review -> active
                         \-> needs_clarification -> submitted
under_review -> rejected
active -> suspended
suspended -> under_review
```

| Status | Meaning | Payment effect |
| --- | --- | --- |
| `not_started` | No provider account exists | Checkout and transfer are blocked |
| `submitted` | Details were sent to the provider | Blocked |
| `under_review` | Provider is verifying the account | Blocked |
| `needs_clarification` | Provider asked for corrected details | Blocked |
| `active` | Provider reports the account can receive funds | Checkout and transfer may proceed |
| `rejected` | Provider refused the account | Blocked |
| `suspended` | RebbaStudio or the provider stopped payouts | New transfers blocked. A reversal may still run |

Only a verified provider response or a verified provider webhook may move the local status to `active`, `needs_clarification`, `rejected`, or back from a provider suspension. A seller cannot mark their own account active. A finance admin may suspend an account locally. Lifting that suspension requires the provider to report the account as payable again.

A bank-detail change returns the account to `under_review`. The previous provider account reference is kept in the audit log. Transfers stay blocked until the account is `active` again.

One active seller account is allowed per payee and provider. A freelancer is unique on provider plus user. A team is unique on provider plus organization.

## 3. Commission rules

No percentage is selected. The rule table may be designed with an empty rate. Checkout stays unavailable while no rule is active, and also while the active rule has no rate.

| Field | Rule |
| --- | --- |
| `version` | Unique increasing integer. Corrections are a new version. |
| `currency` | `INR` |
| `basis` | `percentage_of_agreed_amount` until the business defines another basis |
| `rate_bps` | Integer basis points. Null until finance sets it. No default. |
| `effective_from` / `effective_to` | One active window at a time |
| `created_by` | Finance administrator |

When a rate exists, commission is calculated once, on the server:

```text
commission_minor = agreed_amount_minor * rate_bps / 10000
seller_payable_minor = agreed_amount_minor - commission_minor
```

Integer division only. The remainder stays with the seller. The client cannot submit a commission or a payable amount. The rule version, commission, and seller payable are copied onto the payment intent. They are not written back onto the assignment snapshot. A later rule version does not change an intent already created.

Gateway fees are not part of this formula. The fee is recorded only when the provider reports it. Who bears that fee is still undecided. Until that decision, a transfer is refused if the provider says the transferable balance is smaller than `seller_payable_minor`. The captured amount is not silently reduced.

## 4. State machines

Payment, transfer, refund, and payout are separate. A payment can be captured while the transfer is held and the payout has not started.

### 4.1 Payment

```text
draft -> pending -> authorized -> captured -> partially_refunded -> refunded
                 \-> failed
                 \-> expired
captured -> disputed
disputed -> captured
disputed -> refunded
disputed -> partially_refunded
```

| Status | Set by |
| --- | --- |
| `draft` | Server, when the intent is created |
| `pending` | Server, after the adapter accepts an order |
| `authorized` | Verified provider fetch or webhook, only if the capture mode authorizes first |
| `captured` | Verified provider fetch or webhook, after amount, currency, order id, and intent id match |
| `failed` | Verified provider result, or expiry confirmation |
| `expired` | Server job, after confirming the order is unpaid |
| `partially_refunded` | Verified refund result |
| `refunded` | Verified refund result covering the captured amount |
| `disputed` | Verified provider dispute event, or a finance admin opening a case |

There is no transition caused by a browser success page. An assignment may have many failed or expired intents and only one intent in `draft`, `pending`, `authorized`, `captured`, `partially_refunded`, or `disputed`. A second charge after `refunded` stays blocked until finance writes that rule.

### 4.2 Transfer

A transfer is the provider instruction that reserves or moves the seller share.

```text
not_created -> held -> released -> processed
                   \-> reversed
held -> release_failed
processed -> failed
processed -> reversed
processed -> partially_reversed
```

`held` means the provider accepted a transfer whose settlement is on hold. `released` means RebbaStudio asked the provider to lift the hold. `processed` means the provider accepted the transfer for settlement. `failed` and `release_failed` stay visible to finance. They do not change the agreed amount.

### 4.3 Refund

```text
requested -> pending -> processed
                    \-> failed
requested -> rejected
```

A refund row is inserted as `requested` before the provider call. The provider refund reference is saved. A verified provider result moves it to `processed` or `failed`. `rejected` is a local refusal before the provider call, for example an amount above the remaining balance. The original payment row is not deleted. Payment status moves only after the refund is `processed`.

### 4.4 Payout

A payout is the bank settlement of a processed transfer. It is not the same event as capture.

```text
not_started -> pending -> settled
                      \-> failed
settled -> reversed
failed -> pending
```

`settled` requires a verified settlement event or a settlement fetch, and stores the provider settlement id and UTR when the provider supplies them. A user cannot mark a payout settled. `failed` may return to `pending` only from a later verified provider result.

## 5. Database entity design

These entities are proposed. They are not created by this phase. Money columns are integer minor units with currency `INR`. New payment rows reject any other currency.

### 5.1 Entities

| Entity | Purpose | Key relationships |
| --- | --- | --- |
| `commission_rules` | Versioned rule with a null rate until finance sets one | Referenced by payment intents |
| `seller_accounts` | Local onboarding record and provider account reference | Belongs to a user or an organization |
| `payment_intents` | One checkout attempt, copying the snapshot and the commission | Belongs to an assignment, seller account, and commission rule |
| `gateway_payments` | Provider payment against an intent | Belongs to a payment intent. Unique provider payment id |
| `payment_transfers` | Seller transfer and hold state | Belongs to a payment and a seller account |
| `payouts` | Settlement of a processed transfer | Belongs to a transfer |
| `refunds` | Refund requests and provider refund ids | Belongs to a payment |
| `transfer_reversals` | Recovery of a seller transfer | Belongs to a transfer, and to a refund when the reversal belongs to one |
| `disputes` | Marketplace or provider case | Belongs to an assignment and a payment |
| `ledger_entries` | Append-only double entry | References the payment, transfer, refund, payout, or dispute that caused the posting |
| `webhook_events` | Verified or rejected provider event | Unique provider event id |
| `financial_audit_logs` | Who changed a financial status and why | References the affected row |
| `invoices` | Commercial receipt header | Belongs to a captured payment |
| `reconciliation_runs` | Daily comparison with the provider | Has many mismatch items |
| `reconciliation_items` | One mismatch | Belongs to a run. Does not rewrite money rows |

### 5.2 Relationships

```text
assignments 1 --- * payment_intents
payment_intents 1 --- * gateway_payments
gateway_payments 1 --- 1 payment_transfers
payment_transfers 1 --- * payouts
gateway_payments 1 --- * refunds
payment_transfers 1 --- * transfer_reversals
refunds 1 --- * transfer_reversals
assignments 1 --- * disputes
gateway_payments 1 --- * disputes
seller_accounts 1 --- * payment_intents
commission_rules 1 --- * payment_intents
```

`payment_intents` copies payer, payee, amount, currency, and snapshot version from the assignment. Later assignment edits are already blocked. The intent still keeps its own copy.

`seller_accounts.user_id` is set for a freelancer. `seller_accounts.organization_id` is set for a team. Both are not the payee at the same time.

### 5.3 Constraints

- One open payment intent per assignment.
- Unique idempotency key on the intent and on the refund.
- Unique provider order id, payment id, transfer id, refund id, settlement id, and webhook event id.
- Ledger entries cannot be updated or deleted by application code.
- Every money row stores currency.
- `commission_rules.rate_bps` may be null. An active rule with a null rate cannot be used for checkout.
- No foreign key from a payment row back onto `assignments.agreed_budget`. The assignment amount is read, not recalculated.

### 5.4 Ledger

Each posting is a group of entries that sum to zero in INR paise. The group has one idempotency key.

| Event | Debit | Credit |
| --- | --- | --- |
| Capture | `buyer_payment` for the captured amount | `platform_commission` and `seller_payable` |
| Provider fee, when reported | `gateway_fee` or the account the fee-bearer decision names | The account that funded the fee |
| Hold release does not post money | Status only | Status only |
| Payout settled | `seller_payable` | `seller_settled` |
| Refund processed | The accounts that funded the refund | `refund` |
| Dispute withhold, when the provider reports an amount | `dispute_hold` | The account the provider withheld |

A wrong posting is corrected by a reversing group and a new group, with an audit reason. Amounts are not edited in place. Gateway fees are not estimated.

## 6. Reconciliation

A daily job, not a button that rewrites rows, fetches provider payments, transfers, refunds, and settlements for the period and compares them with local rows.

Compare:

- provider order id, payment id, transfer id, refund id, and settlement id
- amount in paise
- currency
- local payment status against the provider status
- transfer hold and payout status against the provider
- UTR when the provider has settled

A mismatch writes a `reconciliation_items` row and an audit log. It does not change a captured amount, a commission, or a payout status. Finance reviews the item. A correction is a new ledger entry after the provider record is confirmed.

The job also lists intents stuck in `pending` past expiry, transfers stuck in `held` after the release conditions are met, and webhook events in `failed`.

## 7. Authorization

The current `admin` account type can manage every organization and project. That role is not a finance role. A new finance permission is required. An admin who lacks it cannot refund, suspend a seller, activate a commission rule, or replay a webhook.

| Action | Payer / project manager | Seller | Other user | Admin without finance | Finance admin |
| --- | --- | --- | --- | --- | --- |
| Read own seller status | No | Yes | No | No | Yes |
| Start seller onboarding | No | Yes, for their own payee identity | No | No | No |
| Mark a seller active | No | No | No | No | No. Provider result only |
| Suspend a seller locally | No | No | No | No | Yes |
| Start checkout | Yes | No | No | No | No |
| Confirm a browser return | Yes, for that intent | No | No | No | No |
| Read payment status | Yes | Yes, without the payer's private payment method data | No | No | Yes |
| Read seller bank last4 | No | Yes, own account | No | No | Yes |
| Request a refund | Yes | No | No | No | Yes |
| Open a dispute | Yes | Yes | No | No | Yes |
| Submit dispute evidence | Yes | Yes | No | No | Yes |
| Set a dispute outcome | No | No | No | No | Yes |
| Release a hold | No. The server does this when the release rule is met | No | No | No | Yes, with a reason, after the same rule |
| Mark a payout settled | No | No | No | No | No. Provider result only |
| Activate a commission rule | No | No | No | No | Yes |
| Edit a captured amount | No | No | No | No | No |
| Delete a financial row | No | No | No | No | No |
| Replay a failed webhook | No | No | No | No | Yes |

A project manager is the user who `managesProject` for the assignment's project. The payee cannot start checkout or refund the studio. An unrelated user receives 403. The seller sees their own transfers and payouts. The studio sees payment and refund status. Neither sees the other party's bank details.

## 8. Refund and dispute authorization

Refund:

- The payment must be `captured`, `partially_refunded`, or `disputed` under a recorded outcome.
- The amount is a positive integer in paise, not greater than captured minus refunds already `pending` or `processed`.
- The remaining balance is calculated from refund rows.
- If a transfer is `held`, the reversal is requested before the refund.
- If a transfer is `settled`, the refund is not `processed` until the provider confirms it. A failed reversal leaves the refund `failed` and the ledger unchanged.
- A partial refund uses the original integer split unless finance records a different audited allocation.
- After a deliverable is accepted, a refund requires a finance decision or a dispute outcome. It is not automatic.
- Cancellation does not call the provider. If money was captured and no deliverable was accepted, cancellation may create a refund request.

Dispute:

- One open dispute per payment.
- While it is `open`, `evidence_requested`, or `under_review`, the hold is not released, a new transfer is not created, and a new checkout is not started.
- The studio and the seller may submit evidence. They may not set `won`, `lost`, or `closed`.
- A finance admin records the outcome. A provider-owned case follows the provider result.
- Closing a dispute does not refund by itself.
- A provider withhold is posted only for the amount the provider reports.

## 9. Webhook storage and idempotency

The webhook route is public, unauthenticated, excluded from CSRF, and rate limited. It reads the raw body before JSON parsing.

1. Verify the provider signature in constant time. Reject a missing or invalid signature with 400. Do not change money rows.
2. Insert `webhook_events` with a unique provider event id. A duplicate returns 200 and stops.
3. Store the event type, payload hash, received time, and processing status: `received`, `processed`, `ignored`, or `failed`.
4. Dispatch a queue job after the insert commits. The job is idempotent because the provider will retry.
5. The job locks the payment or transfer, fetches the provider object when the event alone is not enough, and applies one allowed transition.
6. Ledger postings use an idempotency key of provider, event id, and account.
7. A temporary database failure returns 500 so the provider retries. A permanent mismatch is stored as `failed` and shown to finance.
8. A settlement event that arrives before the local transfer exists is stored and retried. It does not create a transfer from the webhook alone.

Raw body retention is a counsel decision. Until that decision, production webhooks stay disabled. Invalid signatures may be stored as a hash, timestamp, and source address without the body, if counsel prefers not to keep an unverified payload.

Idempotency keys:

| Action | Key | Duplicate behavior |
| --- | --- | --- |
| Start checkout | Client key, and one open intent per assignment | Return the original intent |
| Provider order | Unique provider order id | Do not create a second intent |
| Provider payment | Unique provider payment id | Update the existing payment |
| Webhook | Provider plus event id | Acknowledge and stop |
| Ledger posting | Posting key | Skip the insert |
| Refund | Unique request key | Return the original refund |
| Hold release | One release per transfer | Return the current transfer |

Database unique keys are the guarantee.

## 10. Security controls

- Never treat a browser payment-success response as capture. Confirm verifies the provider signature, fetches the payment, and checks amount, currency, order id, and intent id.
- Users, project managers, sellers, and finance admins cannot edit a captured amount, a commission snapshot, a ledger line, or a payout status.
- Gateway secrets stay in server environment variables. They are not placed in application code, committed files, logs, or Vite variables. This phase does not add those variables.
- PAN, Aadhaar, document images, and full bank account numbers are not stored unless a later legal and operational decision requires it. The default is not to store them.
- Financial operations use the authorization matrix. Project-management permission is not enough to refund or to activate a commission rule.
- Every status change writes `financial_audit_logs` with actor, from status, to status, reason, and request or event id.
- Financial rows have no application delete path.
- Checkout ignores a client amount, currency, commission, and payee.
- `APP_DEBUG` must be false before a payment error can reach a browser. That production setting is still open.

## 11. Gateway-independent components

These must stay independent of Razorpay and Cashfree:

- assignment snapshot read and the INR eligibility check
- seller account identity and local verification status
- commission rule versions and the integer calculation
- payment, transfer, refund, and payout state machines
- ledger postings and reversing entries
- refund and dispute authorization
- webhook event store, unique event id, and audit log
- reconciliation comparison and mismatch records
- finance permission
- invoice number allocation
- the rule that a browser response cannot capture a payment

These belong only in the adapter:

- provider request and response shapes
- signature algorithm and header names
- mapping from provider status text to the local status
- paise versus a decimal-rupee string at the provider boundary
- provider account reference format
- hold, release, refund, and reversal API calls
- settlement id and UTR field names

The adapter returns a gateway-independent result: provider reference, amount in paise, currency, and local status. Payment services do not branch on provider-specific field names.

## 12. Business decisions still required

These are unchanged from Phase 7.3. None has a value.

- Commission basis, rate, and effective date. The rate stays unset.
- Who bears gateway fees.
- Whether the recommended pay-and-hold rule is accepted.
- Refund window, and who approves a refund after a deliverable is accepted.
- Whether a full refund may be followed by a second charge.
- GST invoice treatment. Until then, a receipt only.
- Whether milestones will exist. They need a new snapshot version.
- Webhook body retention.
- Whether RebbaStudio keeps a seller phone number after sending it to the provider.
- Whether any KYC document must be stored locally. The default is no.

## 13. Implementation dependencies

Implementation has not started, and it should not start while the decision is NO-GO.

Before a sandbox adapter:

1. Written Razorpay answers from Phase 7.3, or a written refusal that moves the plan to Cashfree.
2. The business decisions above, including an explicit empty commission rule.
3. A finance administrator. The local database still has no administrator.
4. Counsel review of payment terms.

Before any shared webhook endpoint:

1. A queue worker.
2. `APP_DEBUG=false` outside local development.
3. The retention decision for webhook bodies.

Before live capture:

1. Sandbox proof that a held transfer can be released, and that a duplicate webhook posts the ledger once.
2. Seller accounts reaching `active` for both a freelancer and a team.
3. One sandbox capture, refund, and settlement matched to the ledger.
4. Production environment values from the earlier audits: HTTPS, MySQL, real mail, and production secrets held outside git.

The next planning or implementation step must not capture funds, choose a commission rate, or treat this document as gateway approval.
