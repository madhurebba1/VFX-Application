# Phase 7.5 — Payment Foundation Review

Date: 21 December 2026

Audit and documentation only. Application code was not changed. No migration was created. No gateway credential or integration was added. No commission rate or business policy was invented. Existing database records were not changed.

Documents reviewed:

- `PHASE_7_1_REPORT.md`
- `PHASE_7_2_PAYMENT_ARCHITECTURE.md`
- `PHASE_7_3_PAYMENT_READINESS.md`
- `PHASE_7_4_PAYMENT_FOUNDATION.md`

Code checked against those documents: `AssignmentService::accept`, `Assignment` commercial guards, `AssignmentPolicy`, `AssignmentResource`, `User::managesProject`, and the Filament assignment form.

## 1. Decision

**NO-GO for foundation implementation.**

Payment integration also remains **NO-GO**.

The Phase 7.1 snapshot is a usable price source for a new INR assignment. The later documents agree on the important safety rules: do not trust the browser, do not charge the project budget, do not convert historical USD rows, do not store gateway secrets, and do not choose a commission rate.

They do not yet form one implementable specification. Phase 7.2, Phase 7.3, and Phase 7.4 disagree on where payment status lives, whether settlement is a transfer state or a payout state, and which rows are exclusive for one assignment. The ledger does not define balanced refund, fee, or dispute postings. Current authorization would let any admin manage every project, and it would hide a team assignment from an organization manager who is not the assignee. Those gaps have to be closed in the design before tables or services are built.

A later design correction can make foundation implementation eligible. This review does not authorize that work.

## 2. What is consistent

These points agree across the four documents and match the current code:

- A new proposal requires a negotiated amount and stores INR.
- Acceptance copies `proposals.estimated_cost` and does not fall back to `projects.budget_max`.
- The assignment stores payer user, hiring organization, payee user, payee organization, payee type, agreed amount in minor units, currency, acceptance time, terms, and snapshot version.
- `assignments.organization_id` is the hiring organization, not the payee.
- Commercial columns are guarded on the Eloquent model. Filament does not dehydrate amount or currency.
- Money conversion uses integers. The API speaks whole rupees. The database stores paise.
- Historical USD amounts were not converted.
- Acceptance does not mark an assignment paid. There is no paid column.
- No commission rate exists in the repository, and none of the payment documents invents one.
- Razorpay Route is a recommendation, not an approval. Cashfree Easy Split is the fallback.
- Gateway secrets are not in the application.

## 3. Critical issues

These block foundation implementation.

### 3.1 Payment status has two owners

Phase 7.2 stores payment status on `payment_intents` and also gives `gateway_payments` its own status. Phase 7.4 keeps both entities and describes one payment state machine, but it does not say which row is authoritative.

If both rows can be `captured`, a webhook can update one and leave the other behind. Refund and dispute rules then read the wrong row.

Required correction: one authoritative payment status. The intent can track the checkout attempt. The captured payment row should own `captured`, `partially_refunded`, `refunded`, and `disputed`. The documents must say that explicitly.

### 3.2 Transfer and payout states conflict

Phase 7.2 and Phase 7.3 put `settled` on the seller transfer. Phase 7.4 removes `settled` from the transfer and puts it on a separate payout.

Phase 7.2 also stores `settled_at`, settlement id, and UTR on `payment_transfers`. Phase 7.4 stores those facts on `payouts`.

Implementation cannot follow both. Phase 7.4 is the later document, but the earlier documents were not marked superseded. Until one model is chosen, a settlement webhook has no single row to update.

### 3.3 One transfer per payment blocks recovery

Phase 7.4 relates one gateway payment to one transfer. Phase 7.2 says a failed transfer may be retried. A one-to-one rule prevents a second transfer after `failed` or `release_failed`.

The design needs either a retry on the same transfer row, with the old provider reference kept in the audit log, or a one-to-many transfer history with only one non-failed transfer. It currently says neither.

### 3.4 The ledger is not yet double-entry for every event

Phase 7.4 says each posting sums to zero. The capture row does that: debit `buyer_payment`, credit `platform_commission` and `seller_payable`.

The refund, fee, and dispute rows do not name both sides. "The accounts that funded the refund" is not a posting rule. The fee row says the debit is `gateway_fee` or "the account the fee-bearer decision names." That decision is unset, so the fee posting cannot be implemented. A payout posting moves `seller_payable` to `seller_settled`, which is consistent only if capture credited `seller_payable` and no partial refund has already reduced it. The partial-refund reduction is not specified.

An append-only table is not an append-only ledger until every event has a balanced posting and a rule for the remaining seller payable.

### 3.5 Legacy acceptance can still create a non-payable or mis-typed assignment

Phase 7.1 still allows a non-INR proposal to be accepted when its currency matches the project currency. New proposals are INR, but an older submitted USD proposal can still become a USD assignment.

Phase 7.1 also says a null proposal `payee_type` is read as `freelancer` at acceptance. The current code does that: `payee_type ?? Freelancer`. A later checkout check that reads only the assignment will see `freelancer` even when the proposal never stored a payee type.

Phase 7.3 and Phase 7.4 correctly say version 1 is not proof of a negotiated price. They require the proposal amount and INR currency to match. They do not say acceptance itself must stop creating USD assignments, and they do not say the payee-type check must read the proposal's stored value rather than the assignment copy.

### 3.6 Current admin and team authorization contradict the finance matrix

`User::managesProject` returns true for every admin. `AssignmentPolicy::view` allows the assignee, a project manager, or an admin. It does not allow a manager of `payee_organization_id`.

Phase 7.4 says an admin without the finance permission cannot start checkout, refund, or read payment status. That is safe only if payment policies stop using `managesProject` as the sole check. The current helper would grant every admin the project-manager payment actions.

Phase 7.4 also says the seller can read payment status. For a team assignment, the assignee is the representative user. Another organization owner or admin cannot view the assignment today. The foundation cannot reuse `AssignmentPolicy::view` unchanged.

### 3.7 Filament can change assignment status outside the service

The Filament assignment form edits `status` as a text field. Phase 7.1 already recorded that Filament can change assignment status. Cancellation is a future refund trigger. A status edit that bypasses `AssignmentService` would cancel the assignment without opening the refund path, or complete it without the deliverable check.

Foundation work that ties money to cancellation or completion cannot start while that form can write status directly.

## 4. Missing requirements

- A single written rule for which table owns each status: intent, payment, transfer, refund, payout, seller account.
- A retry rule for a failed transfer and a failed payout.
- Balanced ledger lines for partial refund, full refund, fee, tax, dispute withhold, and dispute release.
- The remaining seller payable after a partial refund, in paise, including the rounding rule. The commission remainder rule exists. The refund remainder rule does not.
- A rule for a partial refund while the transfer is still held: whether the hold is reduced, replaced, or fully reversed and recreated.
- An always-fetch rule. Phase 7.2 says capture is confirmed by fetching the payment. Phase 7.4 allows a verified fetch or a verified webhook, and fetches only when the event is not sufficient. The stricter rule should be the one implemented.
- A fallback idempotency key if a provider event has no stable event id. The design assumes the provider event id exists.
- Authorization for a team organization manager who is not the assignee.
- A payment policy that does not treat every admin as the payer.
- A prohibition on Filament status edits that bypass the assignment service, or a requirement that Filament call that service.
- Checkout rejection when the proposal `payee_type` is null, even if the assignment says `freelancer`.
- A statement that legacy USD acceptance may continue only as a non-payable historical path, or that it must be closed before payment work. The business has not chosen.
- Overlap protection for commission effective dates. "One active window" is stated. The constraint is not.
- Invoice lines. Phase 7.2 included `invoice_lines`. Phase 7.4 lists only `invoices`.
- What happens when capture succeeds and the held transfer fails. The payment stays captured. The seller is unpaid. The recovery owner and the studio-visible state are not defined.
- What happens when the seller is suspended after capture and before release.
- Evidence storage for disputes. Phase 7.2 said private files. Phase 7.4 says parties may submit evidence and does not say where it is stored or who may download it.
- Webhook replay authorization is assigned to finance, but replay must re-verify the stored body and must not skip the unique event id. That replay rule is not written.
- Queue failure after the webhook row is inserted as `received`. The provider may not retry if the HTTP handler already returned 200. The design returns 200 after insert and processes later. A stuck `received` event needs a recovery job.

## 5. Conflicting design decisions

| Topic | Earlier documents | Phase 7.4 | Conflict |
| --- | --- | --- | --- |
| Payment status owner | Intent status in Phase 7.2, and a separate status on `gateway_payments` | One state machine, owner not named | Cannot implement two writers |
| Settlement | Transfer state `settled` in Phase 7.2 and Phase 7.3 | Payout state `settled` | Same event, two homes |
| Exclusive payment | Phase 7.2: one intent in `draft`, `pending`, `authorized`, or `captured` | Also blocks a new intent during `partially_refunded` and `disputed` | Phase 7.4 is stricter. The earlier rule would allow a second charge during a partial refund |
| Capture proof | Phase 7.2: webhook plus fetch | Phase 7.4: fetch or webhook | Weaker capture rule in the later document |
| Transfer cardinality | Phase 7.2 allows a new transfer after failure | Phase 7.4 relationship is one payment to one transfer | Retry is impossible under the later relationship |
| Refund row states | Phase 7.2: `requested`, `pending`, `processed`, `failed` | Adds `rejected` | Compatible if Phase 7.4 is the later rule, but the documents were not aligned |
| Seller uniqueness | Phase 7.2: unique active account per provider and payee | Same idea, and also stores provider name on the seller | Compatible |
| Commission timing | Phase 7.2 snapshots the rule on the intent, not on the assignment | Same | Consistent |
| Release rule | Recommended, not decided | Still recommended, not decided | Consistent, and still not a business decision |
| Implementation gate | Phase 7.3 and Phase 7.4: payment integration NO-GO | Phase 7.4: implementation should not start while NO-GO | This review keeps that gate |

Phase 7.4 should be treated as the candidate foundation, but only after the conflicts above are resolved in writing. It should not be implemented beside the Phase 7.2 table design.

## 6. Security risks

- **Browser capture.** The documents forbid it. The risk remains until confirm always verifies the signature, fetches the provider payment, and matches amount, currency, order id, and intent id. Phase 7.4's "fetch or webhook" wording is weaker than that rule.
- **Admin overreach.** Any admin currently manages every project. A payment policy copied from `managesProject` would let that admin start checkout and, if refund checks reuse the same helper, request refunds. Phase 7.4 forbids that. The current code does not.
- **Team data exposure and team lockout.** Assignment reads already expose agreed amount, payer, and payee to the assignee and to any admin. A team manager who is not the assignee cannot read the assignment. Payment endpoints must not copy that policy.
- **Raw SQL and Filament.** Model guards do not stop a direct database update. Filament can change assignment status. Neither path writes a financial audit log today.
- **Legacy payee coercion.** Treating a null payee type as freelancer can pay the wrong identity if a historical proposal is accepted and later charged. Checkout must refuse a null proposal payee type.
- **Snapshot tampering.** If checkout reads only `assignments.agreed_budget`, a raw update of that column changes the charge. The required equality check against the proposal amount closes that path only if it is mandatory.
- **Webhook acknowledgment.** Returning 200 after storing `received`, then failing in the queue, can lose the provider retry. The event must remain recoverable without a second ledger post.
- **KYC relay.** Streaming documents to a provider is acceptable only if they are not written to disk, logs, or the audit payload. The design says this. It does not say how request logs will be redacted.
- **Secrets.** No secrets are present. The risk is future placement in Vite, logs, or the repository. The documents prohibit that. `.env.example` does not yet list empty payment variable names, which is correct for this audit because credentials must not be configured here.
- **Debug output.** Local `APP_DEBUG` is still true, from the earlier audits. A payment error must not reach a client while debug is on.
- **Commercial data on the assignment API.** The assignment resource already returns the snapshot to anyone who can view the assignment. That is existing behavior. Payment method data, bank references, and ledger lines must not be added to that public-to-parties resource without a narrower policy.

## 7. Compatibility with Laravel and Vue

The foundation can fit the current stack if it follows the existing boundaries:

- Laravel 12, Sanctum, `/api/v1`, policies, and integer money.
- Vue continues to receive whole rupees and format INR with the existing formatter.
- Assignment commercial columns stay the price source. Payment tables reference `assignment_id` and copy the snapshot. They do not replace those columns.
- The database queue already used for mail can carry webhook jobs. A worker is still required.
- Filament can host finance screens only after the finance permission exists and after assignment status edits go through the service.

Compatibility gaps:

- There is no finance permission, and there is no administrator in the local database.
- Users and organizations have no phone, legal name, PAN, GSTIN, or bank fields. Onboarding cannot be built from the current profile.
- Vue has no seller onboarding, checkout, refund, or payout screen. That is acceptable for a backend foundation, but the API must not depend on a browser success page.
- `AssignmentPolicy` and `managesProject` are not sufficient for the Phase 7.4 matrix.
- Provider service listings still default to USD. They are outside assignment checkout, but they are not an INR catalog.
- Historical assignments and the USD database default remain. Payment code must not migrate them.

## 8. Reconciliation and failure recovery

Phase 7.4 correctly says reconciliation writes mismatches and does not rewrite amounts. It does not define recovery for the failures that will happen.

| Failure | What the documents say | Gap |
| --- | --- | --- |
| Duplicate webhook | Unique event id, return success | No fallback if the event id is missing |
| Webhook before the local payment row | Store and retry | No retry limit or finance alert age |
| Handler stores the event and the job fails | Not specified | Provider may not retry after HTTP 200 |
| Browser confirms, webhook is late | Confirm may fetch | Phase 7.4 does not require the fetch |
| Capture succeeds, transfer creation fails | Payment stays captured | No recovery owner, no retry state, no studio message |
| Hold release fails | Transfer `release_failed` | No rule for a later retry |
| Payout fails | Payout `failed` to `pending` only from a later provider result | No rule for who may request that provider retry |
| Refund succeeds and reversal fails | Refund stays `failed`, ledger unchanged | Platform may still owe the studio. No case record is required |
| Seller suspended after capture | New transfers blocked | Held transfer release is not addressed |
| Reconciliation mismatch | Write an item, do not rewrite money | Status repair after a confirmed provider fetch is not distinguished from an amount rewrite |
| Partial refund during hold | Not specified | Seller payable and held amount can diverge |

Recovery must use the same state machine and the same ledger idempotency keys as the webhook job. A finance admin may replay or retry. That action must not edit a captured amount.

## 9. Missing business decisions and unresolved risks

These remain undecided. This review does not decide them.

- Commission basis, rate, and effective date.
- Who bears gateway fees.
- Whether the studio pays before delivery, and whether seller release waits for an accepted deliverable.
- Refund window, and who approves a refund after delivery is accepted.
- Whether a full refund may be followed by a second charge.
- GST invoice treatment.
- Whether milestones exist.
- Webhook body retention.
- Whether RebbaStudio keeps a seller phone number.
- Whether any KYC document is stored locally.
- Whether legacy USD proposals may still be accepted.
- Whether Route can hold a seller share for a production longer than 45 days, and whether the parent settlement cycle leaves those funds available.
- Whether freelancers and VFX teams are acceptable seller types for the chosen provider.
- The actual fee schedule. Cashfree's published FAQ figure is not a RebbaStudio rate. Razorpay's public FAQ does not state this merchant's rate.

Unresolved product risks:

- A long assignment can outlast a provider hold. That is still unverified.
- A dispute may withhold platform funds without stopping a provider payout. Cashfree's public FAQ says that. It is not confirmed for an account RebbaStudio does not have.
- Terms still say a proposal is not a contract.
- No finance owner exists to activate a rule or review a mismatch.

## 10. Recommended implementation order

Do not start this order while the decision is NO-GO. It is the order to use after the design conflicts are corrected.

1. Write one superseding foundation note that picks the Phase 7.4 payout split, names the status owner for each table, and marks the conflicting Phase 7.2 state lists as replaced.
2. Add the missing ledger postings, refund remainder rule, transfer retry rule, and failure-recovery owners. Do not choose a commission rate.
3. Decide the legacy rule: either stop accepting non-INR proposals, or keep accepting them and mark the resulting assignments non-payable. Require a stored proposal payee type before any charge.
4. Obtain the business decisions in section 9 and the written provider answers from Phase 7.3. If the hold cannot reserve funds, stop.
5. Add the finance permission and stop treating every admin as a project payer. Extend team read access to organization managers of the payee organization.
6. Route Filament assignment status changes through the assignment service before cancellation can affect money.
7. Add seller-account storage with no live KYC until a sandbox account exists.
8. Add payment, ledger, webhook, and audit tables with a fake adapter and no live credentials.
9. Only then add one sandbox adapter, held transfers, refunds, and reconciliation.
10. Live capture stays blocked until sandbox capture, duplicate webhook, refund, and settlement match the ledger, and until production debug, HTTPS, mail, and secrets are in place.

## 11. Review conclusion

The commercial snapshot is strong enough to be the future price source, with the legacy checks in section 3.5. Seller onboarding, commission versioning, webhook idempotency, and the finance matrix are directionally sound.

The foundation is not ready to implement. Payment status ownership, settlement state, transfer retry, ledger balance, legacy payee typing, admin authorization, team visibility, and Filament status edits are unresolved or in conflict.

**Foundation implementation: NO-GO.**

**Payment integration: NO-GO.**
