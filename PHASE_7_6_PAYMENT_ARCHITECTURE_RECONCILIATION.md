# Phase 7.6 — Payment Architecture Reconciliation

Date: 21 December 2026

Documentation and inspection only. Application code was not changed. No migration or table was created. Existing records were not changed. No gateway was configured. No credential was added. No commission rate or commercial policy was invented. Gateway approval is not claimed. No destructive database command was run.

This document supersedes the conflicting status lists in Phase 7.2, Phase 7.3, and Phase 7.4. Those documents remain the history of the design. Where they disagree with this document, this document is the architecture to implement later.

## 1. Executive summary

Phase 7.5 found that the payment documents did not name one owner for payment status, disagreed on whether settlement belongs to a transfer or a payout, left the ledger unbalanced for refunds and fees, and described authorization that the current Laravel code does not enforce.

This reconciliation resolves those design conflicts.

- The payment row owns the money status. The payment intent owns only the checkout attempt.
- A seller transfer is the logical instruction for one payment. A transfer attempt is one provider call. A payout is one provider settlement and may group several seller transfers. Settlement facts live on the payout, not on the transfer.
- Every ledger posting balances in INR paise. Posted lines cannot be edited or deleted.
- Checkout eligibility is stricter than snapshot version 1. A null proposal payee type is not a freelancer. A USD assignment is not payable. Historical rows are not rewritten.
- Team managers of the payee organization can read that team's assignment. A platform administrator is not a project manager and is not a finance administrator.
- API, Filament, jobs, and webhooks must call the same services. Filament currently saves and can delete an assignment without `AssignmentService`.

The architecture is consistent enough to specify. The current code cannot enforce it. Foundation implementation is therefore a **CONDITIONAL GO**, not a GO. Payment capture remains blocked.

## 2. Phase 7.5 issue-by-issue resolution

| Phase 7.5 issue | Status | Resolution |
| --- | --- | --- |
| 3.1 Payment status has two owners | Resolved | Section 3. The payment row is the only money status. The intent cannot be `captured`, `refunded`, or `disputed`. |
| 3.2 Transfer and payout states conflict | Resolved | Section 3. `settled` is a payout state. Phase 7.2 and Phase 7.3 transfer-settled lists are superseded. |
| 3.3 One transfer per payment blocks recovery | Resolved | Section 3. One logical transfer, many attempts. A retry requires a provider fetch of the previous attempt. |
| 3.4 Ledger is not double-entry for every event | Partially resolved | Section 6 defines balanced postings, including refunds, disputes, payouts, and corrections. Gateway-fee posting has two balanced templates, but the business has not chosen who bears the fee. That posting stays unimplemented until the choice is written down. |
| 3.5 Legacy acceptance and null payee type | Partially resolved | Section 8 defines the eligibility rule and the required future acceptance rule. The current code still accepts a matching USD proposal and still treats a null payee type as freelancer. Records were not changed. |
| 3.6 Admin and team authorization | Partially resolved | Section 7 defines least-privilege rules, including team-manager read access. Current `managesProject`, `AssignmentPolicy`, and the assignment index still contradict those rules. |
| 3.7 Filament status bypass | Partially resolved | Section 10 requires one service path. Current Filament edit saves status directly and offers delete. |
| Capture proof weaker in Phase 7.4 | Resolved | Section 9. Capture requires signature verification and a provider fetch. A webhook alone does not capture. |
| Missing webhook event id | Resolved | Section 9. If the provider sends no stable event id, the idempotency key is the provider name plus a hash of the raw body and event type. |
| Transfer failure after capture | Resolved | Section 9. The payment stays captured. The transfer stays failed or unknown. Finance is alerted. A retry follows the attempt rule. |
| Seller suspended after capture | Resolved | Section 9. A held transfer is not released while the seller is not active. The payment is not rewritten. |
| Partial refund while held | Resolved | Section 6 and section 8. The held amount is reduced by a new provider instruction only after the provider confirms the current hold. The ledger uses the refund posting. |
| Dispute evidence storage | Partially resolved | Evidence, if collected later, uses the existing private-file authorization. The retention period and the file rules are not decided. |
| Webhook replay | Resolved | Section 9. Replay reprocesses a stored verified event. It does not insert a second event id and does not skip signature checks on the original receipt. |
| Queue failure after HTTP 200 | Resolved | Section 9. A `received` event older than the retry window is picked up by a recovery job. |
| Commission rate, fee bearer, release rule, refund window, GST, milestones, KYC storage, gateway hold | Unresolved | Sections 11 and 12. These are business or gateway decisions. This document does not invent them. |

## 3. Final source-of-truth decisions

### 3.1 What each record means

| Name | Meaning |
| --- | --- |
| Assignment snapshot | The agreed price, currency, payer, and payee. Not a payment status. |
| Payment intent | One checkout attempt for one assignment. It is not proof that money was captured. |
| Payment | The provider payment that was fetched and matched to an intent. This row owns the money status. |
| Seller transfer | The logical instruction to reserve or move the seller share of one payment. One payment has at most one seller transfer. |
| Transfer attempt | One call to the provider for that transfer. A transfer may have several attempts. At most one attempt is open. |
| Payout | One provider settlement. It may include several seller transfers that the provider settled together. |
| Settlement | The provider fact that a payout reached the seller bank, stored on the payout as settlement id, time, and UTR when supplied. |
| Reconciliation | A comparison of local rows with provider records. It writes mismatches. It does not edit posted amounts. |

A payout groups seller transfers. It is not a second name for one transfer. The link is a payout item: one transfer belongs to at most one settled payout. A failed payout does not mark its transfers settled.

### 3.2 Authoritative payment status

`payments.status` is the only authoritative money status:

`authorized`, `captured`, `partially_refunded`, `refunded`, `disputed`.

`payment_intents.status` is only:

`open`, `failed`, `expired`, `closed`.

`closed` means a payment row exists for that intent. Readers that need to know whether money was captured read `payments.status`. They do not infer capture from the intent.

An assignment may have many failed or expired intents. It may have only one intent that is `open` or `closed` with a payment that is not `refunded`. A second charge after a full refund stays blocked until the business writes that rule.

### 3.3 Who may change status

Only `PaymentStateService` may change intent or payment status. Controllers, Filament, jobs, and webhook handlers call that service. They do not update the status columns themselves.

| Transition | Owner |
| --- | --- |
| Intent `open` | Checkout service, after the snapshot and seller checks pass |
| Intent `failed` or `expired` | Checkout service or expiry job, after a provider fetch shows no capture |
| Intent `closed` | Payment state service, in the same transaction that inserts the payment |
| Payment `authorized` or `captured` | Payment state service, after signature verification and a provider fetch |
| Payment refund states | Payment state service, after a verified refund fetch |
| Payment `disputed` and the return from dispute | Payment state service, after a verified provider dispute result or a finance outcome that the provider result supports |
| Transfer and attempt states | Transfer service, after a provider response or a verified transfer webhook plus fetch |
| Payout states | Payout service, after a verified settlement webhook plus fetch |
| Seller verification status | Seller service, after a verified provider response or webhook |

The browser cannot cause any of these transitions by reporting success.

### 3.4 How a gateway event updates state

1. Verify the signature on the raw body.
2. Insert the webhook event with its idempotency key.
3. Queue the job after that insert commits.
4. The job fetches the provider object. The webhook payload is a hint.
5. The job calls the state service with the fetched amount, currency, and provider ids.
6. The state service locks the local row, rejects an illegal transition, writes the new status, posts the ledger if the transition moves money, and writes the audit log.

A delayed capture webhook is applied if the fetch still matches. An out-of-order settlement webhook is stored and retried until the transfer attempt exists. It does not create a transfer. A duplicate event hits the unique key and stops.

### 3.5 Transfer, attempt, and payout states

Seller transfer:

```text
not_created -> hold_pending -> held -> release_pending -> released
hold_pending -> failed
release_pending -> release_failed
held -> reversal_pending -> reversed
released -> reversal_pending -> reversed
released -> partially_reversed
```

`released` means the provider accepted the release. It does not mean the seller bank was credited.

Transfer attempt:

```text
created -> submitted -> confirmed
                    \-> failed
                    \-> unknown
unknown -> confirmed
unknown -> failed
```

`unknown` means the provider call timed out or returned no usable id. A new attempt is forbidden until a provider fetch shows the previous attempt failed or does not exist. If the fetch finds the previous attempt, that attempt is confirmed and no second provider transfer is created.

Payout:

```text
pending -> settled
        \-> failed
failed -> pending
settled -> reversed
```

Only a verified settlement fetch may set `settled`. A user cannot.

## 4. Entity relationship overview

No table is created by this phase. The later schema should follow these relationships.

```text
assignments 1 --- * payment_intents
payment_intents 1 --- * payments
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

`payments` replaces the earlier idea that both the intent and the gateway payment own capture. The payment row stores the provider payment id, amount in paise, currency, fee and tax when the provider reports them, and the authoritative status.

`seller_transfers` stores the seller account, the current payable amount in paise, and the logical status. It does not store settlement id or UTR.

`transfer_attempts` stores the provider transfer id, attempt number, status, and the provider response reference. The provider transfer id is unique when present.

`payouts` stores provider settlement id, status, amount, UTR, and settled time. `payout_items` links each included transfer and the paise amount of that transfer inside the payout.

`ledger_postings` is the balanced group. `ledger_entries` are the debit and credit lines. Both are insert-only.

Existing assignment columns stay as they are. Payment rows copy the snapshot. They do not update `agreed_budget` or `currency`.

## 5. Payment and settlement state diagrams

```text
Checkout
  intent open
    -> provider order created
    -> browser returns
    -> signature check and provider fetch
    -> payment captured
    -> intent closed
    -> ledger capture posting
    -> seller transfer hold_pending
    -> attempt submitted
    -> transfer held

Release, only after the release rule the business later accepts
  transfer release_pending
    -> attempt or release call confirmed
    -> transfer released
    -> payout pending
    -> settlement fetch
    -> payout settled
    -> ledger payout posting

Failure
  attempt unknown
    -> fetch provider
    -> confirm existing attempt, or mark failed
    -> only then a new attempt

Refund
  refund requested
    -> if transfer held, reverse or reduce the hold after a provider fetch
    -> provider refund
    -> refund fetch
    -> payment partially_refunded or refunded
    -> ledger refund posting
```

Assignment status stays `active`, `completed`, or `cancelled`. Those values are not payment states. `pending` and `submitted` on the assignment enum remain unused and must not be treated as payment states.

## 6. Ledger posting examples

Currency is INR. Amounts are paise. Posted entries cannot be updated or deleted. A correction is a reversing posting plus a new posting, with an audit reason.

### 6.1 Accounts

| Account | Normal side | Meaning |
| --- | --- | --- |
| `gateway_clearing` | Debit | Funds the provider holds for the platform |
| `seller_payable` | Credit | Amount owed to the seller and not yet settled |
| `platform_commission` | Credit | Platform commission recognized at capture |
| `gateway_fee_expense` | Debit | Provider fee, posted only when reported |
| `gateway_tax_expense` | Debit | Tax on the provider fee, posted only when reported |
| `dispute_clearing` | Debit | Amount the provider has withheld |
| `seller_settled` | Credit | Informational credit used only with the payout posting below, so settlement remains visible without editing the capture lines |

The payout posting uses `seller_settled` as the credit and reduces `gateway_clearing`. `seller_payable` is debited in the same posting so the amount owed falls when the provider settles it.

### 6.2 Hypothetical capture

These amounts are illustrations. The commission amount is not a RebbaStudio rate.

Hypothetical agreement: 100,000 paise. Hypothetical commission amount: 10,000 paise. Hypothetical seller payable: 90,000 paise.

| Account | Debit | Credit |
| --- | --- | --- |
| `gateway_clearing` | 100,000 | |
| `seller_payable` | | 90,000 |
| `platform_commission` | | 10,000 |

The posting sums to zero.

### 6.3 Gateway fee

The fee is posted only from the amount the provider reports. The examples use a hypothetical reported fee of 2,000 paise and hypothetical tax of 360 paise. They are not a quote.

If the business later decides the platform bears the fee:

| Account | Debit | Credit |
| --- | --- | --- |
| `gateway_fee_expense` | 2,000 | |
| `gateway_tax_expense` | 360 | |
| `gateway_clearing` | | 2,360 |

If the business later decides the seller bears the fee:

| Account | Debit | Credit |
| --- | --- | --- |
| `seller_payable` | 2,360 | |
| `gateway_clearing` | | 2,360 |

Neither template is active. Fee posting is blocked until that decision exists. The transfer amount must still be checked against the provider's transferable balance.

### 6.4 Partial refund

Hypothetical refund: 20,000 paise of the 100,000 paise capture. Commission reversal uses integer division of the original commission by the refund proportion. The remainder stays with the seller reversal so the posting balances.

Hypothetical commission reversal: 2,000 paise. Hypothetical seller reversal: 18,000 paise.

| Account | Debit | Credit |
| --- | --- | --- |
| `seller_payable` | 18,000 | |
| `platform_commission` | 2,000 | |
| `gateway_clearing` | | 20,000 |

After this posting, hypothetical seller payable is 72,000 paise and hypothetical commission is 8,000 paise. A later payout cannot settle more than the remaining seller payable.

If the transfer is still held, the provider hold must be reduced to the remaining seller payable before or with the refund, and only after a fetch of the current hold. The ledger posting does not happen until the refund fetch confirms the refunded amount.

### 6.5 Full refund

A full refund reverses the remaining commission and the remaining seller payable and credits `gateway_clearing` for the refunded amount. It does not delete the capture posting.

### 6.6 Dispute and chargeback

Hypothetical withhold of 100,000 paise:

| Account | Debit | Credit |
| --- | --- | --- |
| `dispute_clearing` | 100,000 | |
| `gateway_clearing` | | 100,000 |

If the dispute is won, reverse that posting. If the dispute is lost, post the refund against the remaining commission and seller payable, and clear `dispute_clearing` against `gateway_clearing` only for any amount the provider returns. A chargeback fee is posted like a gateway fee, and only when the provider reports it.

### 6.7 Payout

Hypothetical settlement of the remaining 72,000 paise seller payable:

| Account | Debit | Credit |
| --- | --- | --- |
| `seller_payable` | 72,000 | |
| `gateway_clearing` | | 72,000 |
| `seller_settled` | 72,000 | |
| `seller_settled` | | 72,000 |

The last two lines are a memorandum pair so the settled total can be reported without editing history. They sum to zero with the first two lines. If a later design drops the memorandum pair, the first two lines still balance. The memorandum pair must not be posted without the payable reduction.

Hold and release do not post ledger lines. They change transfer status only.

### 6.8 Correction

To correct a posting, insert a reversing posting with every debit and credit swapped, then insert the correct posting. Both postings keep the original posting id in the audit log. No line is edited.

## 7. Authorization matrix

Current code, inspected for this review:

- `User::managesProject` returns true for every admin.
- `User::managesOrganization` and `managedOrganizationIds` also treat every admin as a manager of every organization.
- `AssignmentPolicy::view` allows an admin, the assignee user, or `managesProject`. It does not allow a manager of `payee_organization_id`.
- `AssignmentController::index` lists assignments for the assignee, the project owner, or a manager of the hiring organization. It does not list assignments for the payee organization.
- `ProposalPolicy::accept` uses `managesProject`, so an admin can accept.
- Admin media routes check `isAdmin` separately. That moderation check can stay. It must not be copied into payment services.

Future payment and assignment reads must use these roles. A platform administrator is `account_type = admin` and does not receive finance actions from that fact. A finance administrator holds a separate permission. One person may hold both, and each action checks the permission it needs.

| Action | Freelancer assignee | Team assignee | Payee team manager | Hiring org manager | Project owner | Platform admin | Finance admin |
| --- | --- | --- | --- | --- | --- | --- | --- |
| View assignment and commercial snapshot | Yes | Yes | Yes | Yes | Yes | Yes, for moderation | Yes |
| Deliver work | Yes | Yes | No, unless also the assignee | No | No | No | No |
| Complete or cancel | No | No | No | Yes | Yes | No | No |
| Start seller onboarding | Yes, own freelancer account | No | Yes, for the payee organization | No | No | No | No |
| Start checkout | No | No | No | Yes | Yes | No | No |
| Read payment status | Yes | Yes | Yes | Yes | Yes | No | Yes |
| Request a refund | No | No | No | Yes | Yes | No | Yes |
| Open a dispute | Yes | Yes | Yes | Yes | Yes | No | Yes |
| Set dispute outcome | No | No | No | No | No | No | Yes |
| Release a hold | No | No | No | No | No | No | Only through the release rule |
| Mark paid or settled | No | No | No | No | No | No | No |
| Activate a commission rule | No | No | No | No | No | No | Yes |
| Edit captured amounts | No | No | No | No | No | No | No |

A payee team manager is an owner or admin member of `payee_organization_id`. A hiring organization manager is an owner or admin member of the project's organization. A platform administrator may view an assignment for moderation and may not use that view to move money.

`managesProject` must not be the payment authorization check. Project moderation and financial administration stay separate.

## 8. Legacy assignment eligibility rules

Inspected behavior:

- New proposals store `payee_type` in `ProposalService::payee`. A freelancer with no organization is stored as `freelancer`. A managed organization is stored as `team`.
- `AssignmentService::accept` still uses `$locked->payee_type ?? PayeeType::Freelancer`.
- `acceptableCurrency` still accepts a non-INR proposal when its currency matches the project currency.
- The commercial migration defaulted `snapshot_version` to 1 and backfilled missing payee types as `freelancer`.
- The assignment model blocks Eloquent updates to commercial columns. It does not stop a direct database write. Checkout therefore cannot trust the assignment amount alone.

Checkout is allowed only when every check passes:

1. `assignments.currency` is `INR`.
2. `assignments.agreed_budget` is an integer of at least 100, and divisible by 100, so it is a whole number of rupees in paise.
3. `assignments.payer_user_id` is present.
4. `assignments.assignee_user_id` is present.
5. `assignments.accepted_at` is present.
6. `assignments.proposal_id` is present, and the proposal status is `accepted`.
7. The proposal `user_id` equals `assignments.assignee_user_id`.
8. The proposal `estimated_cost` equals `assignments.agreed_budget`.
9. The proposal `currency` is `INR` and equals the assignment currency.
10. The proposal `payee_type` is not null.
11. The assignment `payee_type` equals the proposal `payee_type`.
12. If the payee type is `freelancer`, both payee organization ids are null.
13. If the payee type is `team`, both payee organization ids are present and equal.
14. The assignment status is not `cancelled`.
15. The seller account for that verified payee is `active`.
16. An active commission rule with a non-null rate exists. No rate is defined by this document.

`snapshot_version` 1 does not satisfy these checks by itself.

Future acceptance, which is not implemented in this phase, must:

- reject a proposal whose currency is not `INR`
- reject a proposal whose `payee_type` is null
- stop using the freelancer fallback
- leave existing USD assignments and historical amounts unchanged

A legacy or ambiguous assignment is rejected for checkout. It is not converted, repriced, or retyped.

## 9. Webhook and retry handling

Webhook handling:

1. Read the raw body.
2. Verify the provider signature in constant time. An invalid signature returns 400 and changes no money row.
3. Build the idempotency key from the provider event id. If the provider sends none, use the provider name, event type, and a hash of the raw body.
4. Insert `webhook_events`. A duplicate key returns 200 and stops.
5. Return 200 only after the insert commits, then process on the queue.
6. The job fetches the provider object and calls the state service.
7. If the local row is not ready, leave the event `received` and retry the job. Do not invent the missing row from the webhook.
8. A recovery job selects `received` events that were not processed and runs the same job. The unique event key and the ledger posting key prevent a second posting.
9. A permanent mismatch, such as the wrong amount or currency, is stored as `failed` and shown to finance. It does not capture.

Capture requires the fetch. The webhook schedules the fetch. The browser confirm path uses the same fetch and the same state service.

Retry rules:

- A transfer attempt in `unknown` is fetched before any new attempt.
- A confirmed provider transfer is never submitted again.
- A failed attempt may be retried only after the fetch confirms failure, and only if the payment is still `captured`, the seller is `active`, and no dispute is open.
- A failed payout is not marked settled by a retry button. A later verified settlement fetch may move it back to `pending` or `settled`.
- Capture that succeeds while the hold fails leaves the payment `captured` and the transfer `failed` or `unknown`. Finance is alerted. The studio is not told the seller was paid.
- If the seller is suspended after capture, a held transfer is not released. The payment row is not edited.
- Finance replay of a failed event uses the stored verified body and the same job. Replay is refused if the original signature was invalid.

## 10. Filament and API enforcement

Current inspection:

- The API update path authorizes `update`, accepts only `completed` or `cancelled`, and calls `AssignmentService::update`.
- Filament `AssignmentResource` exposes `status` as an editable text field. Amount and currency are disabled.
- `EditAssignment` uses Filament `EditRecord`, which saves the model directly. It does not call `AssignmentService`.
- `EditAssignment` also offers `DeleteAction`. Deleting an assignment would remove the commercial snapshot. The API has no assignment delete route.
- No payment, ledger, commission, or seller model exists.

Required enforcement, not implemented here:

- One assignment lifecycle service owns complete and cancel. The API, Filament, and any job call it.
- Filament status is read-only. Complete and cancel are explicit actions that call the service and write an audit log.
- Filament cannot delete an assignment.
- Commercial fields stay read-only on every interface.
- Payment, refund, transfer, and payout services check authorization themselves. A Filament action cannot skip the policy because the panel is admin-only.
- Webhook jobs call the same payment state service as the confirm endpoint.
- Platform administrators may open the moderation screens. Finance actions require the finance permission even inside Filament.

## 11. Remaining business decisions

None of these is decided here.

- Commission basis, rate, and effective date.
- Who bears gateway fees. Until then, fee ledger posting stays blocked.
- Whether the recommended pay-and-hold rule is accepted.
- Refund window, and who approves a refund after a deliverable is accepted.
- Whether a full refund may be followed by a second charge.
- GST invoice treatment.
- Whether milestones exist.
- Webhook body retention and dispute-evidence retention.
- Whether RebbaStudio keeps a seller phone number.
- Whether any KYC document is stored locally. The default remains no.
- Whether a platform administrator may accept a proposal. This document removes payment powers from that role. Proposal acceptance by an admin is a separate product decision. The payer on the snapshot remains the project owner.

## 12. Remaining gateway-dependent decisions

These stay open until a provider answers in writing. No approval is claimed.

- Whether Razorpay Route, or Cashfree Easy Split if Route is refused, will be enabled.
- Whether freelancers and VFX teams can be onboarded.
- Whether a hold reserves the seller share for a production longer than 45 days.
- Whether the parent settlement cycle leaves those funds available until release.
- The contracted fee schedule and settlement cycle.
- Whether one provider settlement can include several transfers, which this design allows, and which identifier links them.
- Refund and reversal behavior after the seller has been settled.
- The exact webhook event names and whether every event carries a stable id.

## 13. Recommended implementation sequence

Do not start this sequence until the conditions in section 14 are accepted. This phase does not start it.

1. Change acceptance so a non-INR proposal and a null payee type are rejected. Do not rewrite historical rows.
2. Change assignment view and list authorization so a payee team manager can read the assignment, and so a platform administrator is not treated as the project manager for payment actions.
3. Remove Filament assignment delete and direct status edits. Route complete and cancel through `AssignmentService`.
4. Add the finance permission. Do not grant it merely because the user is an admin.
5. Add seller-account storage with no live KYC until a sandbox account exists.
6. Add intent, payment, transfer, attempt, payout, refund, dispute, ledger, webhook, and audit tables.
7. Implement checkout eligibility, the state service, and the ledger with a fake provider. No live credentials.
8. Add one sandbox adapter only after the provider answers in section 12.
9. Prove in sandbox that duplicate webhooks post once, an unknown transfer is fetched before retry, and a settlement matches the ledger.
10. Live capture stays blocked until those proofs pass and production debug, HTTPS, mail, and secrets are in place.

## 14. Risks and acceptance criteria

Risks that remain:

- Current code can still accept a USD proposal and can still coerce a null payee type.
- Current authorization still lets any admin manage every project and still hides a team assignment from a non-assignee team manager.
- Filament can still change or delete an assignment outside the service.
- The fee bearer is undecided, so fee posting is not implementable yet.
- Provider hold behavior is unverified.
- Raw SQL can still bypass model guards. Checkout eligibility must compare the proposal and the assignment every time.
- No administrator and no finance administrator exist in the local database.

Acceptance criteria for a later foundation implementation:

- A payment cannot be `captured` from a browser response.
- Intent status and payment status cannot disagree about capture, because only the payment row stores capture.
- A settlement webhook updates a payout, not a transfer.
- A timed-out transfer is fetched before any retry, and a confirmed provider transfer is not submitted twice.
- Every posted ledger group sums to zero in INR paise, and no posted line can be edited or deleted.
- Checkout rejects USD rows, null payee types, mismatched proposal amounts, and snapshot version alone.
- A payee team manager can read the team assignment. A platform administrator cannot refund or release a payout.
- Filament cannot change assignment status or delete an assignment except through the same service as the API.
- No commission rate is hardcoded.
- Historical amounts and currencies remain unchanged.

## 15. Decision

**CONDITIONAL GO for foundation implementation.**

The critical conflicts from Phase 7.5 are resolved in this architecture, except the fee posting, which stays blocked on the fee-bearer decision, and the business and gateway decisions listed above.

GO is not available. The existing assignment and authorization code cannot enforce this design. Acceptance still treats a null payee type as freelancer and still allows a matching USD proposal. `managesProject` still grants every admin project-manager power. Team managers still cannot see a team assignment unless they are the assignee. Filament can still edit status and delete the assignment.

Foundation implementation may start only after the acceptance, authorization, and Filament conditions in section 13 are implemented and tested. Payment capture stays **NO-GO** until the business decisions, provider answers, and sandbox proofs are complete.
