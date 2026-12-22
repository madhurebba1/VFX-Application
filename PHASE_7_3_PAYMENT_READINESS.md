# Phase 7.3 — Payment Readiness Validation

Date: 21 December 2026

Readiness audit only. Application code was not changed. No migration was added. No payment was created. No commission rate was chosen. Razorpay has not approved Route for RebbaStudio, and Cashfree has not approved Easy Split. The application was not deployed.

The recommended gateway remains Razorpay Route, with Cashfree Easy Split as the fallback. That recommendation is carried forward from Phase 7.2. It is not merchant approval.

## 1. Go / no-go

**NO-GO for payment integration.**

A future checkout can trust the commercial snapshot on a new INR assignment. The application cannot onboard a seller, create an order, verify a webhook, post a ledger, refund a payment, or release a payout. The business has not set a commission rule, a fee bearer, a refund window, or a finance owner. Razorpay has not confirmed that a held transfer still reserves funds for a long VFX job.

Integration work should not start until the written Razorpay answers in section 10 are received and the business decisions in section 2 are made. If Route is refused, or a hold does not reserve funds, stop and ask Cashfree the questions in section 11. Do not fall back to a plain checkout that collects into the platform and leaves the seller unpaid.

What is ready to build on, once those answers exist:

- New INR assignments already store the payer, payee, agreed amount, and currency that checkout must use.
- Integer minor-unit money handling already rejects fractional amounts.
- Proposal acceptance already refuses to price work from the project budget.

## 2. Business decisions required

None of these have a value in the repository. Do not fill them with a placeholder rate.

| Decision | Why it blocks integration | Constraint |
| --- | --- | --- |
| Commission basis and rate | Checkout must snapshot a rule version. There is no rule table and no authorized rate. | Store a future rule as version, currency `INR`, basis, integer basis points, and effective dates. Leave the rate empty until finance sets it. Do not seed a percentage. |
| Who bears gateway fees | Route says the transferable amount must be reduced by fees and tax. A seller payable larger than the transferable balance cannot be sent. | Choose platform, seller, or another written allocation. Do not estimate the fee in code. Record the fee only when the gateway reports it. |
| When the studio pays | The assignment is accepted before the work exists. | Recommended rule: the studio may pay while the assignment is `active` or `completed`. Capture does not release the seller. |
| When the seller is released | VFX delivery can run longer than Cashfree's documented 45-day deferred window. | Recommended rule: create the seller transfer on hold after verified capture, and release it only after a deliverable is `accepted`, the assignment is not `cancelled`, and no dispute is open. Completion alone is not the release event. |
| Refund window | The marketplace policy cannot be longer than the gateway allows. Cashfree documents six months. Razorpay's limit for this account is not confirmed. | Finance sets the window. Sellers cannot refund the studio. |
| Refund after an accepted deliverable | Work may already have been approved. | Do not auto-refund. Require a finance decision or a dispute outcome. |
| Cancellation before any deliverable is accepted | The current cancel action only changes assignment and project status. | A captured payment must open the refund path. Cancellation itself must not mark a refund processed. |
| Second charge after a full refund | Not defined. | Block a second checkout until finance writes the rule. |
| GST and invoices | Users and organizations have no GSTIN, PAN, CIN, or registered address. | Issue a commercial receipt only after counsel and the accountant define tax invoices. Do not calculate GST in the first payment slice. |
| Milestones | The snapshot is one agreed amount. | Out of scope. A milestone needs a new snapshot version, not an edit of version 1. |
| Webhook body retention | Raw gateway payloads can contain personal and account data. | Counsel sets the retention period before production webhooks are enabled. |

The commission formula, once a real basis-point rate exists, is integer division of the agreed paise. Remainder stays with the seller. That formula is not a rate and must not be run with a made-up value.

## 3. Gateway approval requirements

RebbaStudio does not have a Razorpay or Cashfree merchant account in this repository. No key, webhook secret, or onboarding status exists. Approval is not claimed.

Route is the intended product. Easy Split is the fallback. Both require the questions in sections 10 and 11 to be answered in writing by the provider before sandbox implementation. A dashboard login is not enablement.

Production capture additionally requires:

- `APP_ENV=production` and `APP_DEBUG=false`
- HTTPS application and frontend URLs
- a real queue worker, because webhook work must survive the HTTP response
- a finance administrator, separate from the existing all-projects admin
- counsel-reviewed payment terms; the current Terms page still says a proposal is not a contract

Those production items are already open from the pre-deployment audit and Phase 6. They are listed here because a payment error must not leak a stack trace, and a webhook must not depend on the request that received it.

## 4. Existing application readiness

Reviewed against `AssignmentService::accept`, the `Assignment` model, `ProposalService`, `Money`, the assignment and proposal API resources, and the Phase 7.1 migration.

### 4.1 Snapshot for a new INR assignment

A proposal accepted by the current code stores:

| Checkout need | Where it lives | Ready |
| --- | --- | --- |
| Project | `assignments.project_id` | Yes |
| Accepted proposal | `assignments.proposal_id`, unique | Yes |
| Payer user | `assignments.payer_user_id`, the project owner, including when an admin accepts | Yes |
| Payer organization | `assignments.organization_id`, nullable when a user hires without an organization | Yes |
| Payee user | `assignments.assignee_user_id` | Yes |
| Payee organization | `assignments.payee_organization_id`, null for a freelancer | Yes |
| Payee type | `assignments.payee_type`, `freelancer` or `team` | Yes for new proposals |
| Agreed amount | `assignments.agreed_budget`, integer minor units copied from `proposals.estimated_cost` | Yes |
| Currency | `assignments.currency` | Yes |
| Acceptance time | `assignments.accepted_at` | Yes |
| Agreed terms and display names | `assignments.commercial_terms` | Yes, as display text |
| Snapshot version | `assignments.snapshot_version` = 1 | Yes, but see the historical caveat below |

The amount is not taken from `projects.budget_max`. Client fields on the accept request are ignored. The model rejects later updates to those commercial columns. Filament can show amount and currency and does not dehydrate edits to them. New projects and new proposals are forced to INR. Zero, negative, fractional, and non-INR proposal amounts are rejected.

`Money::majorToMinor` and `Money::minorToMajor` use integers. The API continues to speak whole rupees. That is the correct boundary for a later Razorpay paise amount. A Cashfree adapter would format paise as a decimal string at the gateway boundary and would still store paise locally.

Assignment status is not a payment status. Acceptance creates `active`. It does not set a paid flag, because there is no paid flag. Completion requires an accepted deliverable and still does not create a payable record.

### 4.2 What the snapshot does not prove

`snapshot_version` defaults to 1, and the Phase 7.1 backfill also filled payer, payee type, and terms on older rows. Version 1 alone does not prove the amount was negotiated.

Older local assignments kept currency `USD` and kept whatever `agreed_budget` they already had, including amounts that were copied from the project maximum before Phase 7.1. Their payee type was filled as `freelancer` when the original type was unknown. Their payer is the project owner at migration time.

A future checkout must reject a row unless all of the following are true:

- `currency` is `INR`
- `agreed_budget` is at least 1
- the linked proposal's `estimated_cost` equals `agreed_budget`
- the linked proposal's `currency` is `INR`
- `payee_type` was stored by proposal submission, not only by the historical freelancer backfill

Current INR rows can meet that test. Historical USD rows must not be converted to make them pass.

### 4.3 Delivery states that a release rule can use

Assignment statuses in code: `pending`, `active`, `submitted`, `completed`, `cancelled`. Acceptance sets `active`. The update service allows only `completed` and `cancelled`. `pending` and `submitted` are unused.

Deliverable statuses: `expected`, `submitted`, `accepted`, `revision_requested`, `rejected`. Completion checks for an `accepted` deliverable. That check is the right release signal. The unused assignment statuses must not be treated as payment states.

Cancellation sets the assignment and the project to `cancelled`. It has no refund side effect, which is correct today and incomplete once money exists.

### 4.4 Identity the snapshot does not contain

Users have a display name and email. They do not have a phone number, PAN, address proof, or bank account. Organizations have a display name, type, location, website, and about text. They do not have a legal name, CIN, GSTIN, registered address, or bank account.

`commercial_terms` copies the display names known at acceptance. Those names are not KYC names. A later profile rename does not change them, and they are still not a legal identity.

Seller onboarding cannot be satisfied from the current profile. The payee link is ready: freelancer to `assignee_user_id`, team to `payee_organization_id`. The KYC payload is not.

## 5. Missing requirements

### 5.1 Seller onboarding and KYC

Not in the application:

- a seller account row keyed to a freelancer user or a team organization
- gateway account id and gateway status
- local status `not_started`, `submitted`, `under_review`, `needs_clarification`, `active`, `rejected`, `suspended`
- bank last four digits for display
- a rule that checkout and transfer require `active`
- a path that sends KYC to the gateway without storing PAN, Aadhaar, or the full account number locally

Razorpay's published individual requirements are owner or signatory PAN and a bank account. Business Linked Accounts are documented as requiring business PAN, GST, and a bank account. Cashfree's published individual requirements are PAN plus one address proof. Business vendors are documented as requiring business PAN and CIN, with GSTIN only after a published settlement threshold. Those lists are documentation, not confirmation that either provider will accept RebbaStudio freelancers and VFX teams. Both providers also need a phone number, which the user table does not have.

A team assignment must onboard the organization. The member who submits the form is a representative, not a second payee.

### 5.2 Payment states

No payment, transfer, refund, or dispute tables exist. The states to add, without overloading assignment status:

Payment: `draft`, `pending`, `authorized`, `captured`, `failed`, `expired`, `partially_refunded`, `refunded`, `disputed`.

Seller transfer: `not_created`, `held`, `released`, `processed`, `settled`, `failed`, `reversed`.

Only a verified gateway fetch or a verified webhook may enter `captured`, `refunded`, `partially_refunded`, or `settled`. The browser must not. One assignment may have many failed or expired attempts and only one open or captured attempt.

### 5.3 Commission configuration

No `commission_rules` table and no finance permission exist. The required shape is a versioned INR rule with an integer basis-point field that stays null until an authorized person sets it. Checkout returns a conflict while no rule is active. The chosen version is copied onto the payment intent. It is not written back onto the assignment snapshot. A later version does not change an intent already created. Filament must not edit the snapshotted commission.

### 5.4 Release, refund, cancellation, and dispute

No code holds, releases, refunds, or opens a dispute.

Release condition for a long-running assignment:

1. Payment is `captured` for the snapshot amount and currency.
2. The seller account is still `active`.
3. The seller transfer was created on hold, not attached to the order.
4. At least one deliverable is `accepted`.
5. Assignment status is not `cancelled`.
6. No dispute is `open`, `evidence_requested`, or `under_review`.
7. Razorpay has confirmed that this hold still reserves the seller share past 45 days and that the parent settlement cycle has not moved those funds out.

If step 7 is not confirmed, do not capture live payments.

Refund policy to implement only after the business sets the window:

- Actor is the project manager for that assignment, or a finance admin. The seller receives 403. Today's general admin must not gain refund power merely by being able to manage every project.
- Amount is a positive integer in paise, not greater than captured minus pending and processed refunds.
- The original payment row stays. A refund is a new row.
- Before release, reverse the held transfer, then refund. Route documents that a new transfer cannot be requested after a refund starts.
- After settlement, a reversal must succeed before the refund is treated as processed. A failed reversal does not change the ledger.
- A partial refund reduces commission and seller payable in the same integer proportion unless finance records a different audited allocation.
- Cancellation does not call the gateway. If money has been captured and no deliverable has been accepted, cancellation may create a refund request. If a deliverable has been accepted, cancellation does not auto-refund.

Dispute policy:

- The studio, the seller, the finance admin, or a gateway notice may open one open case per payment.
- An open case blocks hold release and blocks a new checkout.
- Parties may submit evidence. They may not set the outcome.
- A marketplace outcome does not move money. A refund remains a separate request.
- A gateway chargeback is recorded from the gateway event. Cashfree's FAQ says the withhold comes from the merchant balance and does not stop the vendor. That behavior is not confirmed for a RebbaStudio account and must not be assumed as protection for the platform.

### 5.5 Accounting and reconciliation

No ledger, invoice, settlement id, or UTR exists.

Required records, all append-only:

- a capture posting that splits buyer payment into platform commission and seller payable
- a fee and tax posting only when the gateway reports those amounts
- a settlement posting that moves seller payable to seller settled, with the settlement id and UTR
- a refund posting that reverses the refunded portion and leaves the capture lines in place
- a daily fetch of gateway payments, transfers, refunds, and settlements that writes mismatches as review items and does not rewrite money rows
- invoice numbers allocated in a transaction and never reused, as receipts until GST is decided

Reconciliation identities are the local assignment id, payment intent id, gateway order id, gateway payment id, transfer id, refund id, and webhook event id. Amount comparison uses paise and `INR`.

### 5.6 Webhook security and audit logging

No webhook route, signature check, event store, or financial audit log exists. The queue driver is already `database`, which is a usable place for later webhook jobs. Mail is still `log`, and `APP_DEBUG` is still `true`.

Required controls before any sandbox webhook is enabled in a shared environment, and before any production webhook:

- public route, no session auth, CSRF excluded, rate limited
- signature computed on the raw body and compared in constant time
- Razorpay: HMAC-SHA256 of the raw body, header `X-Razorpay-Signature`, webhook secret
- Cashfree: Base64 HMAC-SHA256 of timestamp plus raw body, header `x-webhook-signature`
- unique (`gateway`, `event_id`) inserted before side effects; a duplicate returns success and posts nothing
- job dispatched after that insert commits
- unknown order, wrong amount, or wrong currency stored as a failed event and not applied
- audit row for every status change: actor, from status, to status, reason, request or event id
- no application path that deletes a payment, refund, transfer, webhook, or ledger line
- secrets only in server environment variables, never in Vite and never committed

Payment confirm from the browser verifies the checkout signature and then fetches the payment. It is a hint. The webhook is the committing event.

### 5.7 Credentials and configuration

Documented names only. No values are set by this audit.

| Variable | Purpose |
| --- | --- |
| `PAYMENT_GATEWAY` | `razorpay_route` or, later, `cashfree_easy_split` |
| `RAZORPAY_MODE` | `test` or `live` |
| `RAZORPAY_KEY_ID` | API key id returned to checkout; still a server-held value |
| `RAZORPAY_KEY_SECRET` | Server only. Used to verify `order_id\|payment_id` and to call the API |
| `RAZORPAY_WEBHOOK_SECRET` | Server only. Signature verification |
| `CASHFREE_ENV` | `sandbox` or `production` |
| `CASHFREE_CLIENT_ID` | Server only |
| `CASHFREE_CLIENT_SECRET` | Server only |
| `CASHFREE_API_VERSION` | Pinned API version, chosen when the adapter is written |
| `CASHFREE_WEBHOOK_SECRET` | Server only, if the enabled product uses a separate webhook secret |

`.env.example` does not contain these names yet. Adding them is an implementation task, and the values stay empty. Test and live keys must not share a webhook endpoint. The frontend may receive the public key id and the order id. It must not receive a secret.

## 6. Security requirements

These are unmet, except where a current control is named.

- Do not trust a frontend success page or a client `paid` flag. No such flag exists, and none should be added to the assignment.
- Verify webhook signatures before parsing side effects.
- Deduplicate webhook event ids with a unique key.
- Ignore client amount, currency, commission, and payee on checkout and refund.
- Allow refunds only to the assignment's project manager or a future finance role.
- Keep the Phase 7.1 model guard on commercial columns. Payment code reads them and does not update them.
- Keep financial rows insert-only. Status moves forward through the state machine. Corrections are reversing rows.
- Do not mark an assignment paid. Derive a payment summary from payment rows.
- Do not store PAN, Aadhaar, document images, or full bank account numbers in RebbaStudio.
- Separate finance permission from the current admin, who can manage every organization and project.
- Turn `APP_DEBUG` off before a payment error can reach a browser.
- Keep gateway secrets out of git, logs, and the Vue bundle.

Existing controls to preserve: unverified users cannot publish or propose; the proposal owner cannot accept; acceptance is transactional; one non-cancelled assignment per proposal; strangers do not receive the assignment resource.

## 7. Unverified assumptions

The following are not facts about a RebbaStudio account. They are documentation notes or design choices that still need confirmation.

- Route can be enabled for this marketplace.
- Individual freelancers and registered VFX teams are both acceptable Linked Account types.
- A transfer created on hold reserves the seller share until RebbaStudio releases it, including productions longer than 45 days.
- The parent settlement cycle does not pay the same funds to the platform bank before that release.
- Linked Account settlement is either two working days or the parent schedule. Razorpay's public pages say both.
- Route's payment-gateway fee and transfer fee are whatever the agreement states. No percentage is on the Route FAQ reviewed in Phase 7.2.
- Cashfree's FAQ figure of 0.2% per split plus payment-gateway charges is not a quote to RebbaStudio.
- Cashfree's 45-day cap sends unsplit funds to the merchant. That is why it is the fallback, not the first choice.
- Cashfree disputes are withheld from the merchant balance and do not stop vendor settlement.
- Penny testing and Cashfree's bank verification are required, and the verification charge is not a published number.
- A new Razorpay Linked Account cannot receive a transfer during the documented 24-hour cooling period.
- VPA settlement is instant, capped, and unavailable with test keys. It is not the planned payout rail.
- Historical `snapshot_version` 1 means "negotiated price." It does not.
- Display names in `commercial_terms` are legal beneficiary names. They are not.
- The current admin role is an acceptable finance operator. It is not.
- Sandbox behavior will match production hold, fee, and KYC behavior. It has not been tried. No sandbox call was made in this audit.

## 8. Gateway question lists

Ask Razorpay these questions directly. Do not treat a public doc page as the account answer.

### 8.1 Razorpay Route

1. Can this merchant be approved for Route, and what business category will the VFX marketplace use?
2. Are individual freelancers eligible Linked Accounts with PAN and a bank account, without GST?
3. Are independent teams, studios, and production companies eligible, and which of PAN, GST, CIN, and entity type are mandatory for each?
4. What phone, email, and address fields are required that RebbaStudio does not store?
5. Can checkout collect INR only, and will a non-INR order be rejected?
6. Can a transfer be created from a captured payment with settlement on hold, rather than attached to the order?
7. Does that hold reserve funds until we release it when a job runs longer than 45 days?
8. Can the parent settlement cycle move the captured funds to our bank before the hold is released, and what balance must remain for the release to succeed?
9. After release, which settlement schedule applies, and is it two working days, the parent schedule, or another cycle on this account?
10. What are the payment-gateway fee, the transfer fee, and the tax on each, and who is billed?
11. How does a full refund reverse one Linked Account transfer?
12. How does a partial refund reverse part of that transfer?
13. What happens if the seller bank no longer has balance for a reversal after settlement?
14. Can a transfer be created after a refund has started?
15. Which webhook events fire for capture, failure, transfer processed, transfer failed, settlement, reversal, and Linked Account KYC?
16. Is the signature HMAC-SHA256 of the raw body in `X-Razorpay-Signature` using the webhook secret on this account?
17. How are test-mode Linked Accounts and webhooks enabled, and which events cannot be simulated?
18. What is the refund time limit on this account?

### 8.2 Cashfree Easy Split

Ask these only if Route is refused or the hold does not reserve funds.

1. Can this merchant enable Easy Split in production, and for which collection product?
2. Can a freelancer be an individual vendor with PAN and address proof and no GSTIN?
3. Can a team be a business vendor, and when is GSTIN actually required?
4. What phone and bank or UPI fields are required?
5. Can an order be created in INR with no `order_splits`, and can Split After Payment be called later?
6. What is the exact time window for that later split before the funds settle to the merchant?
7. Can deferred settlement cover a production longer than 45 days? If not, where does the money go on day 46?
8. What payment-gateway fee and per-split fee will this agreement charge? The public FAQ's 0.2% is not accepted as the contract price.
9. Which settlement modes are available, and what is the cycle on this account rather than the sample "T+2" text?
10. How is a full refund funded before the split, while the vendor share is deferred, and after the vendor is settled?
11. How is a partial refund allocated, and what happens if the vendor balance is short?
12. Do disputes withhold the merchant balance only, and can vendor settlement continue during a dispute?
13. Which webhooks fire for payment, vendor status, and vendor settlement, including failure and reversal?
14. Is the signature Base64 HMAC-SHA256 of timestamp plus raw body?
15. Can sandbox Easy Split be enabled on a test merchant, and can settlement be simulated without a live transfer?
16. Is the documented six-month refund limit the limit on this account?

## 9. Recommended implementation sequence

Do not start step 3 until steps 1 and 2 are done. Do not capture a live payment in any step.

1. Send section 10 to Razorpay. If the hold or the entity types fail, send section 11 to Cashfree and stop the Route plan.
2. Record the business decisions in section 2, including an explicit empty commission rule until finance sets the rate. Have counsel review the paid-marketplace terms.
3. Add seller-account storage and a payout-profile screen that can represent `not_started` through `active`. Do not collect live KYC before a sandbox account exists.
4. Add the payment, transfer, refund, dispute, ledger, webhook, and audit tables. Keep them empty of live traffic. Keep assignment commercial columns unchanged.
5. Add a finance permission and a read-only finance view. Do not let the existing admin role refund or edit ledger rows.
6. Implement one sandbox adapter. Create orders without a split. Confirm amount and currency from the snapshot. Verify signatures with test secrets held outside git.
7. Add the held transfer and the release rule. Prove in sandbox that a hold survives and that a duplicate webhook does not post twice.
8. Add refund, cancellation handling, and dispute freeze. Compare one sandbox settlement and one sandbox refund to the ledger.
9. Only after that, repeat the production configuration work already listed in Phase 6. Production keys stay off until the sandbox cases pass.

## 10. Decision

**NO-GO.**

The new INR assignment snapshot is a valid price, payer, and payee source. Seller KYC, commission, checkout, webhooks, the ledger, refunds, disputes, and gateway approval are absent. Payment integration must wait for written provider confirmation and the business decisions in this report.
