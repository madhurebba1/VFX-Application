# Phase 7.7 — Assignment and Authorization Hardening

Date: 21 December 2026

This phase implements the existing-code corrections required by Phase 7.6. It does not implement payments, create payment tables, configure a gateway, add credentials, or invent a commission rate. Historical assignment rows were not rewritten. `migrate:fresh` was not run.

## 1. Decision

**GO for payment foundation implementation.**

The Phase 7.6 code prerequisites are satisfied:

1. Acceptance rejects a non-INR proposal, a null payee type, and an unknown payee type. The freelancer fallback is gone.
2. A payee team manager can read that team's assignment. A platform administrator is not treated as the project manager.
3. Filament cannot delete an assignment or save status directly. Complete and cancel go through `AssignmentService`.
4. Finance administration is a separate permission. An admin account does not receive it automatically.

Payment capture remains **NO-GO**. Commission, fee bearer, gateway answers, seller accounts, payment tables, and sandbox proofs are still outstanding. Those belong to later phases.

## 2. Files changed

New:

- `backend/app/Casts/PayeeTypeCast.php`
- `backend/app/Models/AssignmentAuditLog.php`
- `backend/app/Support/AssignmentSnapshot.php`
- `backend/database/migrations/2026_12_21_170000_add_finance_admin_and_assignment_audit_logs.php`
- `backend/tests/Feature/AssignmentAuthorizationTest.php`
- `PHASE_7_7_ASSIGNMENT_AUTHORIZATION_HARDENING.md`

Updated:

- `backend/app/Services/AssignmentService.php`
- `backend/app/Models/Proposal.php`
- `backend/app/Models/Assignment.php`
- `backend/app/Models/User.php`
- `backend/app/Policies/AssignmentPolicy.php`
- `backend/app/Policies/ProjectPolicy.php`
- `backend/app/Policies/ProposalPolicy.php`
- `backend/app/Policies/DeliverablePolicy.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/app/Http/Controllers/Api/V1/AssignmentController.php`
- `backend/app/Http/Middleware/EnsureCapability.php`
- `backend/app/Filament/Resources/AssignmentResource.php`
- `backend/app/Filament/Resources/AssignmentResource/Pages/EditAssignment.php`
- `backend/tests/Feature/CommercialTermsTest.php`
- `backend/tests/Feature/VerificationTest.php`
- `frontend/src/components/forms/ProjectManagePanel.vue`

The unused Filament view page created during this work was removed. The assignment edit page is no longer registered.

## 3. Before and after

### Proposal acceptance

Before:

- A null `payee_type` was stored as freelancer.
- A proposal whose currency matched the project could be accepted even when that currency was USD.
- Acceptance did not re-read the stored assignment and compare it with the proposal.

After:

- A null payee type is rejected.
- An unknown payee type is rejected. `PayeeTypeCast` keeps the raw value so an unknown database string does not throw on load and is not converted to freelancer.
- Only `INR` can be accepted. Existing USD amounts are not converted.
- The amount must be an integer of at least 100 paise and divisible by 100.
- A freelancer proposal cannot name a payee organization. A team proposal must name one.
- After insert, the assignment is refreshed and `AssignmentSnapshot::matches` compares currency, amount, payer, assignee, acceptance time, payee type, and payee organization with the locked proposal. A mismatch rolls the transaction back.
- Acceptance still locks the proposal and project, rejects a second active assignment, and treats a unique `proposal_id` conflict as HTTP 409.
- Accept, complete, and cancel write `assignment_audit_logs`.

### Authorization

Before:

- `User::managesProject`, `managesOrganization`, and `managedOrganizationIds` returned true for every admin.
- A payee team manager could not read the team assignment unless they were the assignee.
- Assignment delivery allowed an admin.
- The hire capability middleware allowed every admin through.

After:

- Project management requires ownership or a current owner/admin membership of the project's organization.
- Organization management requires a current owner/admin membership of that organization.
- A platform admin may view an assignment for moderation and may not accept, complete, cancel, or deliver.
- A finance admin is `users.finance_admin`. The column is not mass-assignable. The `finance-admin` gate does not follow from `account_type = admin`.
- A payee team manager may view the assignment and its deliverables. They may not complete, cancel, or deliver unless they are also the assignee or a hiring-side manager.
- Removing that membership removes the access.

### Filament

Before:

- Assignment status was an editable text field.
- `EditAssignment` saved the model directly and offered delete.

After:

- The assignment resource is list-only.
- Status, amount, and currency are disabled and not dehydrated.
- Create, edit, delete, and bulk delete are denied.
- Complete and cancel are visible only when the signed-in user can update the assignment. Both call `AssignmentService::update` with source `filament`.
- `GET /admin/assignments/{id}/edit` is not registered.

### Frontend

`ProjectManagePanel` shows the assignment workspace when the signed-in user's first organization is the payee organization. Complete and proposal actions stay on the hiring side. The visual design was not redesigned.

## 4. Policy and permission matrix

A payee team manager is a current owner or admin member of `payee_organization_id`. A hiring organization manager is a current owner or admin member of the project's organization. A finance administrator is a user with `finance_admin = true` and an active account. One person may hold both admin and finance flags; each action checks the permission it needs.

| Action | Freelancer assignee | Team assignee | Payee team manager | Hiring org manager | Project owner | Platform admin | Finance admin |
| --- | --- | --- | --- | --- | --- | --- | --- |
| View assignment | Yes | Yes | Yes | Yes | Yes | Yes, for moderation | Yes |
| List own or managed assignments | Yes | Yes | Yes | Yes | Yes | Yes, all assignments | Yes, all assignments |
| Deliver work | Yes | Yes | No, unless also the assignee | No | No | No | No |
| Accept a proposal | No | No | No | Yes | Yes | No | No |
| Shortlist or decline a proposal | No | No | No | Yes | Yes | No | No |
| Complete or cancel | No | No | No | Yes | Yes | No | No |
| Delete an assignment | No | No | No | No | No | No | No |
| Finance gate | No | No | No | No | No | No, unless `finance_admin` is set | Yes |
| Create a project | Only with `can_hire` | Only with `can_hire` | Only with `can_hire` | Only with `can_hire` | Only with `can_hire` | No, unless `can_hire` | No, unless `can_hire` |

`managesProject` is the hiring-side check. It is not granted by admin status. Payment actions are not implemented in this phase. The matrix above is the assignment and project authorization those later actions must keep.

## 5. Tests and validation

Commands actually run:

- `php artisan test` from `backend`: **56 passed, 458 assertions**, 8.89s.
- `php artisan test --filter=AssignmentAuthorizationTest`: **13 passed, 60 assertions**.
- `php artisan route:list --path=assignments`: API index, show, update, and deliverable routes. Filament exposes only `admin/assignments`. There is no assignment edit or delete route.
- `php artisan route:list --path=proposals`: proposal API routes remain. Filament still has proposal index and edit.
- `php artisan route:list --path=admin/assignments`: one index route.
- `npx vue-tsc --noEmit`: exit 0.
- `npm run build`: production build succeeded.

`AssignmentAuthorizationTest` covers:

- Null payee type rejection.
- Unknown payee type rejection.
- USD proposal rejection, with the proposal row left unchanged.
- Valid INR acceptance and snapshot match.
- Snapshot mismatch after a stored amount is changed, and acceptance rollback when the stored amount does not match the proposal.
- Rejection of an amount that is not whole rupees.
- Team manager read access, and denial of complete.
- Access removed after that manager's membership is deleted.
- Unrelated team manager denied.
- Ordinary team member denied.
- Freelancer assignee can read, cannot cancel, cannot accept, and a stranger cannot read.
- Hiring organization manager can accept path via service, read, and cancel, with an audit row.
- Admin and finance admin cannot accept, shortlist, create a project without `can_hire`, or cancel. Admin can view. Finance gate is false for a plain admin and true for a finance admin.
- Filament delete, edit, and create are denied. Admin does not see complete or cancel. The edit URL returns 404.
- A repeated acceptance does not create a second assignment.

Existing tests were kept. The historical USD test now asserts that a new USD acceptance is rejected and that a pre-existing USD assignment keeps its amount and currency. The acceptance rollback test now uses an INR freelancer proposal so the transaction path is still exercised.

Concurrency: PHPUnit uses SQLite `:memory:`. The duplicate test is a sequential second acceptance plus the unique `proposal_id` constraint and `lockForUpdate`. A multi-process race was not run.

Browser check on the local app:

- Studio owner of `phase-7-inr-glass-sequence` still sees the accepted ₹95,000 INR proposal, the active assignment, and Complete assignment.
- The freelancer assignee sees the same accepted amount, can submit a deliverable, and does not see Complete assignment.
- No local team assignment exists, so the payee-manager screen was not exercised in the browser. That path is covered by the API tests.

## 6. Historical records

Local SQLite was migrated forward with `php artisan migrate --force`. The new migration added `users.finance_admin` defaulting to false and an empty `assignment_audit_logs` table.

Assignment rows before and after that migration:

| id | proposal | agreed_budget | currency | payee_type | status |
| --- | --- | --- | --- | --- | --- |
| 1 | 1 | 1200000 | USD | freelancer | active |
| 2 | 2 | 1200000 | USD | freelancer | completed |
| 3 | 4 | 150000 | USD | freelancer | active |
| 4 | 5 | 640000 | USD | freelancer | active |
| 5 | 6 | 9500000 | INR | freelancer | active |

Those amounts, currencies, payee types, and statuses were unchanged. No assignment was deleted. No finance admin was created. The audit table remained empty because this phase did not accept or complete a local assignment.

## 7. Phase 7.6 prerequisites

| Prerequisite | Status |
| --- | --- |
| Reject non-INR acceptance | Satisfied |
| Reject null payee type and stop the freelancer fallback | Satisfied |
| Leave historical rows unchanged | Satisfied |
| Payee team manager can read the team assignment | Satisfied |
| Platform admin is not a project manager | Satisfied |
| Filament cannot delete an assignment or edit status directly | Satisfied |
| Complete and cancel use `AssignmentService` | Satisfied |
| Separate finance permission | Satisfied |
| Automated tests for the corrections above | Satisfied |

All Phase 7.6 code prerequisites for starting foundation implementation are satisfied.

## 8. Remaining limitations

- Payment capture, checkout, refunds, transfers, payouts, and the ledger are not implemented.
- No seller-account table exists.
- No commission rate exists.
- Fee bearer, hold period, refund window, GST, and gateway approval remain undecided.
- Checkout eligibility is defined in `AssignmentSnapshot`, but no checkout service calls it yet.
- A direct SQL write can still change a stored assignment amount. Acceptance now re-reads the row. A later checkout must compare the proposal and the assignment again.
- Filament proposal and project resources can still edit status and delete those records. Assignment deletion is closed.
- The Vue workspace treats the user's first organization as the managed organization. The API checks every current owner or admin membership.
- `OrganizationPolicy::create` still allows an admin account to create an organization. That does not grant project management or finance actions.
- Platform admins can still view proposals and non-public projects for moderation.
- No finance administrator exists in the local database.
- Multi-process acceptance was not executed.

## 9. What this phase did not do

- No payment, transfer, payout, or ledger table was created.
- Razorpay and Cashfree were not configured.
- No payment credential was added.
- No commission rate was invented.
- Historical assignments were not deleted or rewritten.
- `migrate:fresh` was not run.
