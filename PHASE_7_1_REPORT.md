# Phase 7.1 Report — Commercial Terms and INR Assignment Snapshot

Date: 21 December 2026

Phase 7.1 freezes the negotiated commercial terms when a studio accepts a proposal. It does not collect payment, calculate a platform commission, or connect a payment gateway.

## 1. Summary of implementation

New projects and new proposals are stored in INR. A proposal now requires a negotiated whole-rupee amount. That amount is stored as integer paise. Acceptance copies the stored proposal amount and currency into one assignment, together with the payer, the payee, the payee type, the acceptance time, and a version 1 snapshot of the agreed terms.

The project budget is never used as the agreed price. Later edits to the project budget, the proposal, a profile, or an organization name do not rewrite the assignment snapshot. Historical USD rows keep their original currency and amounts. No exchange rate is applied.

Payment status is not set by acceptance. The assignment stays `active` until the existing delivery workflow changes it.

## 2. Files changed

New:

- `backend/app/Enums/PayeeType.php`
- `backend/app/Support/CommercialBackfill.php`
- `backend/database/migrations/2026_12_21_130000_add_commercial_terms_to_proposals_and_assignments.php`
- `backend/tests/Feature/CommercialTermsTest.php`
- `PHASE_7_1_REPORT.md`

Backend updates for this phase:

- `backend/app/Support/Money.php`
- `backend/app/Services/ProposalService.php`
- `backend/app/Services/AssignmentService.php`
- `backend/app/Services/ProjectService.php`
- `backend/app/Http/Requests/Api/V1/StoreProposalRequest.php`
- `backend/app/Http/Requests/Api/V1/StoreProjectRequest.php`
- `backend/app/Http/Requests/Api/V1/UpdateProjectRequest.php`
- `backend/app/Http/Controllers/Api/V1/ProposalController.php`
- `backend/app/Policies/ProposalPolicy.php`
- `backend/app/Models/Proposal.php`
- `backend/app/Models/Assignment.php`
- `backend/app/Http/Resources/Api/V1/ProposalResource.php`
- `backend/app/Http/Resources/Api/V1/AssignmentResource.php`
- `backend/app/Http/Resources/Api/V1/ProjectResource.php`
- `backend/app/Filament/Resources/ProposalResource.php`
- `backend/app/Filament/Resources/AssignmentResource.php`
- `backend/tests/Feature/MarketplaceTest.php`
- `backend/tests/Feature/VerificationTest.php`

Frontend updates for this phase:

- `frontend/src/utils/format.ts`
- `frontend/src/types/index.ts`
- `frontend/src/services/catalog.ts`
- `frontend/src/services/mapApi.ts`
- `frontend/src/data/projects.ts`
- `frontend/src/components/cards/ProjectCard.vue`
- `frontend/src/components/forms/ProposalDialog.vue`
- `frontend/src/components/forms/ProjectManagePanel.vue`
- `frontend/src/views/public/PostProjectView.vue`
- `frontend/src/views/public/ProjectDetailView.vue`
- `frontend/src/views/public/ProjectsExploreView.vue`

Other files already modified before this phase were left as they were. They were not reverted and they are not part of this commercial-terms change.

## 3. Database changes and migrations

Forward migration `2026_12_21_130000_add_commercial_terms_to_proposals_and_assignments`.

Proposals gain:

- `currency` (`char(3)`, nullable)
- `payee_type` (nullable string)
- `payee_organization_id` (nullable foreign key to `organizations`)

Assignments gain:

- `payer_user_id` (nullable foreign key to `users`)
- `payee_organization_id` (nullable foreign key to `organizations`)
- `payee_type` (nullable string)
- `accepted_at` (nullable timestamp)
- `snapshot_version` (unsigned small integer, default 1)
- `commercial_terms` (nullable JSON)

Existing columns are reused: `projects.currency`, `projects.budget_min`, `projects.budget_max`, `proposals.estimated_cost`, `assignments.project_id`, `assignments.proposal_id`, `assignments.assignee_user_id`, `assignments.organization_id` (the hiring organization), `assignments.agreed_budget`, and `assignments.currency`.

The migration backfill copies a project's currency code onto proposals whose currency is null. It fills a missing assignment payer from the project owner at migration time, sets a missing payee type to `freelancer`, fills `accepted_at` from `started_at` or `created_at`, and copies proposal terms into `commercial_terms` when that JSON is null. It does not write `agreed_budget` or `currency`, and it does not convert amounts.

`php artisan migrate --force` applied only this migration to the local SQLite database. `migrate:fresh` was not run. PHPUnit continues to use an in-memory SQLite database and does not touch that file. The column types are compatible with the intended MySQL deployment.

After the local migration, existing USD projects still had currency `USD` and their original `budget_max` values. Existing assignment `agreed_budget` and `currency` values were unchanged. Some older assignments already stored the pre-7.1 fallback of the project budget; those historical values were not rewritten.

## 4. Currency compatibility decisions

- New projects always persist `currency = INR`. The API rejects any other currency on create. Omitting currency still stores INR.
- The database default on `projects.currency` remains `USD` so the original migration and existing rows are not rewritten. Application writes set the code explicitly.
- Project updates do not accept a currency field, so an existing project's currency cannot be changed through the API.
- New proposals always store `INR`, even when the related project is an older USD project.
- Amounts are unsigned integer minor units (rupees or historical dollars × 100). API requests and responses use whole major units. `Money::majorToMinor` and `Money::minorToMajor` use integer arithmetic. Fractional amounts are rejected. The maximum major amount is 42,949,672 so the minor value fits an unsigned 32-bit integer.
- A legacy proposal with a null currency receives the related project's currency code during migration. The amount is not changed.
- Acceptance allows INR always. A non-INR proposal is accepted only when its currency exactly matches the project's stored currency. Amounts are not converted. A null amount, a null currency, or a mismatched currency is rejected with HTTP 409.
- Historical proposals with a null `payee_type` are read as `freelancer` at acceptance. The migration does not guess that an old proposal was a team proposal.
- Display uses `₹` for INR and `$` for USD. Any other or missing code is shown with its code, not relabeled as INR.
- Explore filter bands are labeled in rupees. They are the existing numeric bands, not converted historical USD amounts.
- Profile hourly rates and provider service rates still have no currency of their own. They were not relabeled or converted.

## 5. Proposal submission workflow

`POST /api/v1/projects/{project}/proposals` requires `estimated_cost` as an integer from 1 to 42,949,672. Currency, when sent, must be `INR` after uppercasing. The service stores INR and the minor-unit amount regardless of the project budget.

The optional `rate` string is not the commercial amount. `budget_max` is not copied into `estimated_cost`.

Payee identity is chosen at submission:

- A freelancer with no organization is `payee_type = freelancer`.
- An account type that requires an organization (independent team, VFX studio, production company) must send an `organization_id` the user manages. That organization cannot be the hiring project's organization. The proposal is stored as `payee_type = team`.

The proposal dialog shows the estimated project budget separately from the negotiated amount, previews the INR amount before submit, and shows the submitted amount, currency, and letter afterward.

## 6. Proposal acceptance workflow

`PATCH /api/v1/proposals/{proposal}/status` with `status: accepted` is authorized with `ProposalPolicy::accept` before `AssignmentService::accept`. The actor must manage the project and must not be the proposal owner. A freelancer therefore receives 403 rather than a later conflict.

Inside one database transaction the service:

1. Locks the proposal and the project.
2. Requires status `submitted` or `shortlisted`.
3. Locks non-cancelled assignments for the project and rejects the request if one already exists.
4. Requires `estimated_cost` of at least 1. It does not fall back to `budget_max`.
5. Resolves the currency with the compatibility rule above.
6. Creates one assignment from the stored proposal, not from the request body.
7. Maps a unique-constraint violation on `proposal_id` to HTTP 409.
8. Marks the proposal accepted, declines other submitted or shortlisted proposals for the project, and sets the project to `assigned`.

The acceptance request cannot change the amount. Extra amount or currency fields are ignored.

The studio workspace shows the project title, freelancer or team name, proposed amount, currency, availability, and letter before confirmation. The confirmation states that acceptance records the terms and does not collect a payment.

## 7. Assignment snapshot structure

Version 1 is the accepted agreement. A later amendment must be a new snapshot version. No amendment API was added, and nothing in this phase overwrites version 1.

| Meaning | Storage |
| --- | --- |
| Project | `assignments.project_id` |
| Accepted proposal | `assignments.proposal_id` (unique) |
| Payer user | `assignments.payer_user_id` = project owner at acceptance, including when an admin accepts |
| Payer organization | existing `assignments.organization_id` = project organization |
| Payee user | existing `assignments.assignee_user_id` = proposing user |
| Payee organization | `assignments.payee_organization_id` |
| Payee type | `assignments.payee_type` (`freelancer` or `team`) |
| Agreed amount | existing `assignments.agreed_budget`, minor units copied from `proposals.estimated_cost` |
| Currency | existing `assignments.currency`, copied from the proposal |
| Acceptance time | `assignments.accepted_at` (and `started_at`) |
| Agreed terms and names | `assignments.commercial_terms` JSON: role, letter, rate, availability, estimated days, payer name, payer organization name, payee name, payee organization name |
| Snapshot version | `assignments.snapshot_version` = 1 |

`organization_id` remains the hiring organization. It is not the payee.

The assignment model refuses updates to those commercial attributes. The proposal model refuses changes to amount, currency, payee, and term fields once the proposal is accepted. Filament forms for those commercial fields are disabled and are not dehydrated. Status changes still follow the existing assignment workflow and do not touch the snapshot. Direct SQL can bypass the model guards; the assignment columns are copies, so a later proposal edit still does not change them.

The API exposes `payer`, `payee`, `terms`, `snapshot_version`, and `accepted_at` on the assignment resource. `agreed_budget` remains the major-unit amount. There is no paid flag.

## 8. API changes

Unchanged route shape under `/api/v1`.

- Create project: currency must be INR. Budgets are whole integers.
- Update project: budgets remain editable. Currency is not accepted.
- Create proposal: `estimated_cost` required, currency INR, optional `organization_id` for a team payee.
- Proposal resource adds `currency`, `payee_type`, and `payee_organization_id`. `estimated_cost` is returned in major units.
- Accept proposal: response still returns the proposal and the created assignment. The assignment now includes the commercial snapshot.
- Assignment list and show return the snapshot fields. The list already includes assignments for the assignee and for a user who owns or manages the project.

## 9. Security and authorization checks

- Only a user who manages the project can accept, and the proposal owner cannot accept their own proposal.
- Proposal updates remain limited to the proposal owner for withdrawal. Another user cannot change the proposal.
- The accepted amount is read from the stored proposal. A client-supplied amount on the status request is not written.
- Assignment commercial fields cannot be replaced through the model, the assignment update endpoint, or the Filament form.
- Private proposal and assignment reads stay behind the existing policies.
- Duplicate acceptance returns 409. Concurrent requests are serialized with row locks, an existing-assignment check, and the unique `proposal_id` constraint.
- No payment secrets or commission figures were added.

## 10. Automated test results

`php artisan test` — 43 passed, 398 assertions, exit 0. Duration 6.49s. PHPUnit uses in-memory SQLite.

`CommercialTermsTest` covers:

1. Proposal submission requires an amount.
2. New proposal currency is INR.
3. Zero and negative amounts are rejected.
4. Invalid currency is rejected.
5. Project budget is not substituted for the proposal amount.
6. Authorized acceptance creates one assignment.
7. The assignment stores the payer and the payee.
8. The assignment stores the accepted amount and currency.
9. The snapshot is preserved.
10. Editing the project budget does not change the assignment amount.
11. Editing a proposal after acceptance cannot change the snapshot.
12. A second acceptance, including after the proposal status is moved back to submitted while the assignment still exists, does not create another assignment.
13. Unauthorized users cannot accept, and private commercial information stays protected.
14. Historical USD currency and amounts are preserved by the backfill.
15. A team representative is snapshotted as the payee.
16. New projects are INR and reject other currencies.
17. A direct assignment update cannot replace the accepted amount.

Existing marketplace, verification rollback, review, media, and account tests still pass. The rollback test still proves that a failed assignment create leaves no accepted proposal.

`npx vue-tsc --noEmit` — exit 0.

`npm run build` (`vue-tsc -b` and Vite) — exit 0. Vite built in 2.38s.

## 11. Manual test results

Checked in the running local app (`http://localhost:5173`, API `http://127.0.0.1:8000`) as the existing Phase Six Studio and Phase Six Provider accounts.

- Posting "Phase 7 INR Glass Sequence" stored project 5 with currency INR and estimated budget ₹80,000–₹1,20,000. The project page labels that range as the estimated budget.
- The freelancer proposal form required a negotiated amount, previewed it in INR, and submitted ₹95,000. The proposal dialog then showed ₹95,000, currency INR, and the letter, separate from the estimated budget. Stored row: proposal 6, `estimated_cost` 9,500,000, currency INR, `payee_type` freelancer.
- The studio workspace listed Phase Six Provider, ₹95,000, currency INR, the letter, and the estimated budget. Accept opened a confirmation with the project title, name, role, ₹95,000 · INR, availability, letter, and the sentence that acceptance records the terms and does not collect a payment.
- Confirm acceptance created exactly one assignment (id 5): payer user 16, payer organization 7, payee user 15, payee type freelancer, `agreed_budget` 9,500,000, currency INR, `snapshot_version` 1, `accepted_at` set, and the letter plus both names in `commercial_terms`. Status remained `active`. No payment was recorded.
- The workspace then showed status Accepted, estimated budget ₹80,000–₹1,20,000, and accepted amount ₹95,000 with INR.
- A second accept request that also sent `estimated_cost: 1` and `currency: USD` returned HTTP 409. The assignment count stayed 1 and the amount stayed ₹95,000.
- Changing the project budget to ₹10,000–₹20,000 left the assignment at ₹95,000 INR. The budget was then restored to ₹80,000–₹1,20,000. The assignment amount did not change.

Not exercised in the browser:

- A team representative submitting and being accepted. That path is covered by `CommercialTermsTest`.
- A freelancer calling the accept endpoint. That path is covered by the policy test and returns 403.
- Two processes accepting the same proposal at the same instant. Windows PHPUnit does not share the in-memory database across connections, so the concurrent case is covered by locks, the unique key, a sequential second accept, and a status-reset retry. A real multi-process race was not run.
- Re-accepting a historical USD proposal in the UI. The local USD rows were inspected after migration and covered by the backfill test. Their amounts and currency codes were unchanged.

## 12. Remaining limitations

- No checkout, commission, refund, payout, or payment-gateway integration. Acceptance does not mark an assignment paid.
- `projects.currency` still defaults to USD at the database level. New application writes set INR. A raw insert that omits currency would still get the old default.
- Historical proposals with a null `estimated_cost` cannot be accepted. The project budget is not substituted.
- Historical assignments that already stored `budget_max` as `agreed_budget` were not recalculated.
- The backfilled payer is the project owner at migration time, not a separately proven acceptance-time owner. Historical team payees were not recorded, so those rows are marked `freelancer`.
- Snapshot version 1 cannot be amended in place. A future change needs a new version and a new record of what changed. That workflow is not implemented.
- The public Terms page still says a proposal is not a contract. Acceptance stores commercial terms and still does not collect payment.
- Profile hourly rates have no currency.
- Explore budget bands are labeled with ₹ but are not converted from USD.
- Filament can still change assignment status. It cannot edit the commercial snapshot fields.
- A raw SQL update can bypass the model guards.
- There is no finance role. Project managers who can already accept proposals can read the commercial snapshot.
- Provider service rates still use the older whole-unit helpers and were left unchanged.

## 13. Recommended next phase

Keep this snapshot as the only price a future payment can charge. The next phase should record seller onboarding (who can be paid, and whether the payee is a freelancer or a team organization) and choose a gateway that can reference assignment id, payer, payee, agreed amount, currency, and acceptance time. Razorpay Route and Cashfree Easy Split were the candidates named in the Phase 7 audit. Do not calculate a commission or start payouts until that onboarding and the gateway choice are explicit.

This phase does not process payments.
