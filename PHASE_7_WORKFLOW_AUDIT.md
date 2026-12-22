# RebbaStudio Phase 7 Workflow Audit

Audit date: 21 December 2026  
Scope: existing Vue 3 frontend, Laravel 12 API, Filament admin, local SQLite data, and the payment architecture required for Option B.  
Method: read-only review of `PRE_DEPLOYMENT_AUDIT.md`, `PHASE_6_REPORT.md`, routes, controllers, policies, services, migrations, Filament resources, frontend views, and PHPUnit tests. Application code was not changed. Existing records were kept. No `migrate:fresh` or destructive database command was run. Render deployment was not started.

Local record counts at audit time: 17 users, 0 administrators, 7 organizations, 4 projects, 5 proposals, 4 assignments, 2 conversations, 1 review, 4 media assets.

## 1. Executive summary

**Verdict: NOT READY FOR A PAID MARKETPLACE LAUNCH**

RebbaStudio already has a working hire path: verified accounts can publish a project, submit a proposal, accept that proposal, create one assignment, upload a deliverable, complete the assignment, and leave a review. Media submission and admin moderation APIs exist. Messaging exists as an HTTP API.

The product is not yet a complete business workflow. Several API capabilities have no signed-in screens. Public profiles do not show stored reviews. Team invitations have no frontend. Private attachments can be listed, but the Vue app does not download them. There is no reporting or dispute workflow. There is no payment, invoice, commission, payout, or financial audit trail.

Option B requires in-platform payment between a hiring studio and a freelancer or team. An ordinary checkout product is not enough. Marketplace settlement needs a split or linked-account product, seller KYC, webhook verification, and an immutable ledger. Razorpay Route and Cashfree Easy Split are the relevant Indian products to evaluate. Neither is integrated. No gateway credentials exist in this repository. Commission percentages were not chosen and must not be hardcoded until the business sets them.

The first implementation task is to freeze the commercial terms of an assignment: payer, payee, currency, and agreed amount. Checkout cannot start safely until that snapshot exists.

## 2. Module-by-module audit

### 2.1 Authentication and account management

**Existing functionality.** Registration, login, logout, email verification, verification resend, forgot password, password reset, account settings, and password change. Unverified users can sign in and edit settings. Protected marketplace actions require a verified, active account. Suspended login is rejected. Password reset deletes all tokens. Password change keeps the current token and deletes the others.

**Frontend.** `/login`, `/register`, `/verify-email`, `/forgot-password`, `/settings`. Auth state lives in `frontend/src/stores/auth.ts`.

**API.** `POST /api/v1/auth/register`, `login`, `forgot-password`, `reset-password`; `GET /api/v1/auth/email/verify/{id}/{hash}`; `POST /api/v1/auth/logout`; `GET /api/v1/auth/user`; `POST /api/v1/auth/email/verification-notification`; `GET|PUT /api/v1/users/me`; `PUT /api/v1/users/me/password`; `GET /api/v1/users/{user}`.

**Database.** `users`, `password_reset_tokens`, `personal_access_tokens`. Users have `account_type`, `can_hire`, `can_provide_services`, `status`, and soft deletes.

**Validation and authorization.** Public registration cannot create an admin. Auth routes are throttled. Settings and password change require Sanctum and an active account. A user can read only their own account or, if admin, another account.

**Tests.** Covered by `MarketplaceTest`, `VerificationTest`, and `AccountAndMediaDisplayTest`.

**Missing.** No account deactivation API, no session list, no suspend API outside Filament, and no inbox confirmation of verification mail. Local mail is still `log`. Local database has no administrator.

### 2.2 Freelancer profiles and portfolios

**Existing functionality.** Public provider listing and profile. A provider can update a profile. Settings currently save title, location, and bio. Profile, cover, and portfolio images can be uploaded. Portfolio records can be created through the API.

**Frontend.** `/talent`, `/talent/:slug`, `/settings` (`AccountSettingsView.vue`), `/media`. Talent cards and profiles read catalog and media APIs. Public money is formatted as USD. `mapApi.ts` sets `reviews` to an empty array and `credits` to an empty array, so stored reviews never appear on the public profile.

**API.** `GET /api/v1/providers`, `GET /api/v1/providers/{provider}`, `PUT /api/v1/provider-profile`, `POST /api/v1/provider-services`, `GET /api/v1/portfolios/{portfolio}`, `PUT /api/v1/portfolios`, plus media routes.

**Database.** `provider_profiles`, `provider_services`, `portfolios`, `media_assets`.

**Validation and authorization.** Profile update requires `can_provide_services`. Provider listing filters `can_provide_services` and the presence of a profile. It does not filter suspended or unverified accounts.

**Tests.** Partial. Image upload and public profile image display are tested. Full profile field editing, provider-service listing, and portfolio update are not.

**Missing.** Settings do not edit skills, software, availability, years, or rates. There is no list or delete API for provider services. `PUT /api/v1/portfolios` always creates a new row. Portfolio media is not linked from that API. Public profiles show `0 years` and empty sections when those fields were never filled.

### 2.3 Team management and invitations

**Existing functionality.** Independent teams, studios, and production companies can own an organization. Managers can invite a member by email. The invitee can accept a token if the signed-in email matches. Invitations expire after 7 days. An owner role cannot be granted by invitation.

**Frontend.** No team, member, or invitation screen. Registration can create a team account, but there is no later team workspace.

**API.** `POST /api/v1/organizations`, `PUT /api/v1/organizations/{organization}`, `POST /api/v1/organizations/{organization}/invitations`, `POST /api/v1/invitations/{token}/accept`.

**Database.** `organizations`, `organization_members`, `organization_invitations`. Member roles are stored on the pivot.

**Validation and authorization.** Organization create is limited to team, studio, production, and admin accounts. Update and invite require organization owner or admin membership. Admins are treated as managers of every organization.

**Tests.** Partial. Invitation creation is tested. Accept, duplicate invite, member removal, and role change are not.

**Missing.** No member list, remove member, change role, leave organization, list invitations, or cancel invitation. Invite does not reject an existing member or a second pending invite for the same email. No frontend accept page.

### 2.4 Studio profiles and organization management

**Existing functionality.** Public studio listing and profile. Studio profile update API exists. Registration as a VFX studio creates an organization and studio profile.

**Frontend.** `/studios`, `/studios/:slug`. No studio settings screen for headline, team size, specializations, or services.

**API.** `GET /api/v1/studios`, `GET /api/v1/studios/{organization}`, `PUT /api/v1/studios/{organization}`, plus organization routes.

**Database.** `organizations`, `studio_profiles`, `organization_members`.

**Validation and authorization.** Studio update uses organization update permission.

**Tests.** Partial. Studio registration, location update, and studio showreel visibility are tested.

**Missing.** No Vue editor for studio profile fields. Organizations without a studio profile do not appear in `/studios`. Media upload attaches the first organization membership, not a chosen organization.

### 2.5 VFX categories and services

**Existing functionality.** Public category and service catalogs. Filament can edit categories and services. Providers can create a service listing through the API.

**Frontend.** `/services` and category links on explore pages. No provider UI for offering a priced service.

**API.** `GET /api/v1/categories`, `GET /api/v1/services`, `GET /api/v1/services/{service}`, `POST /api/v1/provider-services`.

**Database.** `categories`, `services`, `provider_services`. Provider service prices default to currency `USD`.

**Validation and authorization.** Catalog reads are public. Service listing requires provide capability.

**Tests.** Partial. Categories are created inside other tests. Catalog endpoints themselves are not directly asserted.

**Missing.** No admin API for catalog CRUD. No frontend for provider services. Currency on service listings is USD, which does not match an Indian marketplace settlement design.

### 2.6 Project creation and management

**Existing functionality.** A hiring account can create a draft or open project, update it, publish a draft, close it, and attach a private file. Public listing hides drafts and cancelled projects. Invalid budgets are rejected.

**Frontend.** `/post-project`, `/projects`, `/projects/:slug`. Posting publishes an open project. The detail page shows listing fields and attachment names. Attachment click opens a modal and does not call the download API.

**API.** `GET /api/v1/projects`, `GET /api/v1/projects/{project}`, `POST /api/v1/projects`, `PUT|PATCH /api/v1/projects/{project}`, `DELETE /api/v1/projects/{project}`, `POST .../publish`, `POST .../close`, `POST .../attachments`, `GET .../attachments/{attachment}/download`.

**Database.** `projects`, `project_attachments`. Project currency defaults to `USD`. Budgets are stored as integers.

**Validation and authorization.** Create requires hire capability. Update, publish, close, and attachment upload require project management. Download is allowed for the manager or the assigned provider. Delete is limited to drafts.

**Tests.** Covered for create, draft privacy, budget validation, and attachment authorization.

**Missing.** No attachment delete. Close currently moves the project to cancelled. Assigned projects can still be edited. The Vue app has no draft manager, close action, or attachment download. `mine=1` without a signed-in user falls back to the public list.

### 2.7 Proposal submission and acceptance

**Existing functionality.** A verified provider can submit one active proposal to an open project. The hiring manager can shortlist, decline, or accept. Acceptance creates one assignment, declines the other open proposals, and marks the project assigned. Duplicate proposals return 409. Assignment creation failure rolls the acceptance back.

**Frontend.** Proposal dialog on the project page. The hiring owner sees proposals in `ProjectManagePanel` and can shortlist, accept, or decline. The dialog sends role, letter, rate, and availability. It does not send `estimated_cost` or `estimated_days`.

**API.** `POST /api/v1/projects/{project}/proposals`, `GET /api/v1/projects/{project}/proposals`, `GET /api/v1/proposals`, `GET /api/v1/proposals/{proposal}`, `PATCH /api/v1/proposals/{proposal}/status`.

**Database.** `proposals`, `proposal_portfolio`.

**Validation and authorization.** Create requires provide capability, an open project, and a user who is not the project owner. Status updates are allowed for the proposal owner, the project manager, or an admin. The service then limits the owner to withdrawal.

**Tests.** Covered, including rollback.

**Missing.** The frontend proposal lookup reads only the first 50 of the user's proposals. Organization managers who are not the project owner do not see the proposal panel, because the panel checks `ownerId` only. Project proposal lists are unpaginated. Acceptance currently sets `agreed_budget` from `estimated_cost`, or from `budget_max` when the proposal has no estimated cost. Because the Vue form does not send estimated cost, accepted work can be priced at the project maximum rather than a negotiated amount.

### 2.8 Assignment and project lifecycle

**Existing functionality.** Assignment starts as `active`. The assignee can submit a deliverable. The manager can accept, request revision, or reject. Completion requires an accepted deliverable and marks the project completed. Cancellation marks the project cancelled.

**Frontend.** The project workspace can submit a deliverable, approve or request revision, complete the assignment, and publish a review. It does not offer reject, cancel, or deliverable download.

**API.** `GET /api/v1/assignments`, `GET /api/v1/assignments/{assignment}`, `PATCH /api/v1/assignments/{assignment}`, `GET|POST /api/v1/assignments/{assignment}/deliverables`, `PATCH /api/v1/deliverables/{deliverable}`, `GET /api/v1/deliverables/{deliverable}/download`.

**Database.** `assignments`, `deliverables`. Assignment currency defaults to `USD`. `agreed_budget` is informational today.

**Validation and authorization.** View is limited to assignee, project manager, or admin. Update is limited to the project manager. Delivery is limited to the assignee or admin.

**Tests.** Covered for submit, revision, accept, complete, and download authorization.

**Missing.** `pending` assignment status and `expected` deliverable status are unused. The workspace loads assignments with the default page size of 15, so a later assignment can be missed. There is no payment hold tied to completion. Completing an assignment does not create a payable record.

### 2.9 Messaging and private attachments

**Existing functionality.** Verified users can open a conversation, list messages, post a message, and mark a conversation read. Participants only. Project attachments are stored privately and downloaded only by authorized accounts.

**Frontend.** No inbox, thread, or notification screen. The hire dialog states that it does not send a message. Attachment UI does not download the file.

**API.** `GET|POST /api/v1/conversations`, `GET|POST /api/v1/conversations/{conversation}/messages`, `POST /api/v1/conversations/{conversation}/read`, plus project attachment routes. LiveKit token issue exists and returns unavailable when credentials are empty.

**Database.** `conversations`, `conversation_user`, `messages`, `project_attachments`.

**Validation and authorization.** Conversation view and message require participation or admin. Attachment download requires project file permission.

**Tests.** Attachment authorization is covered. Conversation create, read, and post are not covered by the current PHPUnit suite. Live API checks in earlier phases confirmed participant access and stranger denial.

**Missing.** No Vue messaging. Conversation open does not require a hiring relationship or NDA acceptance. Messages have no attachments. Hire dialog is not connected to conversations.

### 2.10 Media and showreel management

**Existing functionality.** Providers can submit an external YouTube link or upload a video for RebbaStudio review. Images are stored and can be public. Owners can update or delete their submissions. Public profile media is listed after approval or publication rules. Bunny playback and LiveKit tokens are implemented and stay unavailable until credentials exist.

**Frontend.** `/media` shows both submission options and the owner's submission list.

**API.** `POST /api/v1/media`, `GET /api/v1/media/my`, `GET|PUT|DELETE /api/v1/media/{media}`, public media lists, `GET /api/v1/media/{media}/access`, `POST /api/v1/showreels/playback`.

**Database.** `media_assets`, `media_review_logs`, `media_publications`, `media_consent_records`.

**Validation and authorization.** Video submission requires consent fields. Owners manage their own assets. Public access follows visibility and review status.

**Tests.** Covered, including YouTube rejection and safe transport errors.

**Missing.** Live Bunny playback was not tested. Provider profile `showreel_video_id` can be set directly and is not tied to the moderated media record. Bunny playback treats any active provider with a matching video id as public. Upload organization is the first membership.

### 2.11 Admin media moderation

**Existing functionality.** Admins can list, inspect, preview, approve, reject, publish, and remove media through the API and Filament. Review decisions are written to `media_review_logs`.

**Frontend.** No marketplace admin UI. Moderation is Filament at `/admin` plus the admin media API.

**API.** `GET /api/v1/admin/media`, `GET /api/v1/admin/media/{media}`, `POST .../approve|reject|publish|remove`, `GET /api/v1/media/{media}/preview`.

**Database.** Media review and publication tables.

**Validation and authorization.** Admin media routes require an admin account. Non-admin approval is forbidden.

**Tests.** Covered with factory admins. Live moderation was not run because the local database has 0 administrators.

**Missing.** Admin media index is unpaginated. Publish records YouTube metadata and does not call a YouTube upload API. No live admin account.

### 2.12 Notifications and activity history

**Existing functionality.** Database notifications exist for verification, invitations, proposals, deliverables, and messages. Users can list their notifications and mark one read.

**Frontend.** No notification bell, inbox, or activity feed.

**API.** `GET /api/v1/notifications`, `PATCH /api/v1/notifications/{notification}`.

**Database.** `notifications`.

**Validation and authorization.** A user can read and mark only their own notifications.

**Tests.** Partial. Several flows fake notifications. The inbox endpoints are not tested.

**Missing.** No mark-all-read, unread count, preferences, or media-review notifications. No activity history for project, payment, or dispute events.

### 2.13 Reviews and ratings

**Existing functionality.** After an assignment is completed, the hiring side can review the provider, and the provider can review the organization or the hiring user. Duplicate and stranger reviews are rejected. Public review lists exist.

**Frontend.** The project workspace can publish a review after completion. Public talent and studio profiles do not load review API data. `mapApi.ts` hardcodes empty reviews and a zero rating.

**API.** `POST /api/v1/reviews`, `GET /api/v1/providers/{provider}/reviews`, `GET /api/v1/organizations/{organization}/reviews`.

**Database.** `reviews`. Rating is an unsigned tiny integer. A review has one subject: user or organization.

**Validation and authorization.** `ReviewPolicy::create` returns true. `ReviewService` enforces completion, participation, and one review per subject.

**Tests.** Covered.

**Missing.** Public profiles do not display reviews. No review edit, report, or moderation workflow beyond Filament edit. Public review lists are unpaginated.

### 2.14 Reporting and dispute management

**Existing functionality.** None. There is no report, dispute, chargeback, or case table, route, policy, or screen.

**Frontend.** None.

**API.** None.

**Database.** None.

**Validation and authorization.** None.

**Tests.** Missing.

**Missing.** Abuse reports, assignment disputes, payment disputes, evidence upload, admin case handling, and outcome history. This module is required before Option B payments, because refunds and chargebacks need a case record.

### 2.15 Search, filters and pagination

**Existing functionality.** API lists support pagination. Providers accept `q` and `availability`. Projects accept `q`, `category`, `status`, `sort`, and `direction`. Studios accept `q`. Services accept category. The Vue explore pages load catalog pages and then filter in the browser.

**Frontend.** `/talent`, `/studios`, and `/projects` have search and filters. Filtering is client-side after the catalog is collected.

**API.** See the list endpoints above. Default page size is 15, maximum 50.

**Database.** Indexes exist on common status and owner columns. Search uses `LIKE`.

**Validation and authorization.** Public catalog reads. `mine` project listing requires a signed-in owner check only when the flag is used with a user.

**Tests.** Partial. One project category and page-size assertion exists.

**Missing.** Explore pages do not use server-side filters. Large catalogs will download every page before filtering. Admin media and owner media lists are unpaginated. Proposal lists for a project are unpaginated.

### 2.16 Admin dashboard and role permissions

**Existing functionality.** Filament dashboard with counts for users, organizations, open projects, proposals, assignments, and reviews. Filament resources exist for users, organizations, projects, proposals, assignments, reviews, categories, services, and media. Panel access is limited to an active admin account.

**Frontend.** Marketplace Vue app has no admin screens.

**API.** Admin media routes. Other admin edits happen in Filament.

**Database.** Admin is an `account_type`, not a separate role table.

**Validation and authorization.** `User::canAccessPanel` requires admin and active status. There are no per-resource Filament policies. Any admin can edit marketplace records, including raw project status.

**Tests.** Panel access is tested. Resource permissions and dashboard widgets are not.

**Missing.** No support role, finance role, or moderator role. No financial dashboard. Local database has 0 administrators. API admins are treated as managers of every organization and project.

## 3. Completed functionality

These workflows exist in the current application and have either automated or earlier live evidence:

- Account registration for freelancer, team, studio, and production company.
- Login, logout, email verification, password reset, and password change.
- Public talent, studio, project, and service browsing.
- Hiring account project creation.
- Provider proposal submission.
- Proposal shortlist, decline, and acceptance.
- Single assignment creation with rollback on failure.
- Deliverable upload, revision, approval, and assignment completion.
- Review creation after completion.
- Profile image upload and public image access.
- YouTube link submission and RebbaStudio upload submission.
- Admin media approve, reject, publish, and remove APIs.
- Private project attachment authorization.
- Conversation API authorization.
- Filament admin gate for non-admin users.

## 4. Missing functionality

### Priority

**Critical — required before launch**

1. Production configuration, real mail, MySQL, admin account, and counsel-reviewed legal pages remain open from earlier audits.
2. Payment system for Option B is absent.
3. Assignment payable snapshot is absent. Depends on proposal acceptance.
4. Seller onboarding and KYC status are absent. Checkout depends on an active seller account.
5. Dispute and refund workflow is absent. Payments depend on it.
6. Currency and commission policy are undecided. Gateway integration depends on both. The schema and Vue formatter currently use USD; the Indian marketplace products reviewed here settle in INR.

**High — important for the first release**

1. Signed-in messaging inbox. Depends on the conversation API, which already exists.
2. Vue download for private attachments and deliverables. Depends on existing authorized download routes.
3. Public profile reviews. Depends on existing review APIs.
4. Team invitation accept and member management. Depends on the existing invitation API plus missing member APIs.
5. Provider and studio profile editors.
6. Organization managers need the project workspace, not only the owner user.
7. Notification inbox.
8. Finance admin role separate from general content admin.

**Medium — shortly after launch**

1. Server-side explore filters instead of downloading every catalog page.
2. Portfolio update instead of repeated create.
3. Provider service listing management.
4. Attachment delete.
5. Media review notifications.
6. Pagination for admin media and project proposals.
7. Hide or fill empty profile fields such as `0 years`.

**Low — future enhancement**

1. LiveKit calling UI.
2. Bunny playback UI after credentials exist.
3. Activity feed across projects and payments.
4. Saved searches.
5. Multi-currency support after INR launch is stable.

### Dependencies

```text
Verified accounts
  -> project publish
    -> proposal
      -> assignment commercial snapshot
        -> seller KYC active
          -> checkout and webhook confirmation
            -> commission and seller payable
              -> payout tracking
                -> invoice
Dispute and refund rules must exist before live capture.
Messaging and private files should exist before paid delivery starts.
Admin finance tools depend on the ledger, not on Filament project edits.
```

### Gap list

Critical gaps for a paid marketplace:

- No payment initiation, gateway integration, seller onboarding, commission, payout, invoice, refund, or webhook handling.
- No dispute or reporting workflow.
- Assignment commercial terms are not a locked payable snapshot. Vue proposals omit estimated cost, so acceptance can fall back to project `budget_max`.
- Currency defaults to USD. Indian marketplace products documented here settle in INR.
- No signed-in inbox, even though messaging is required for production communication.
- No administrator in the local database.
- Production mail, MySQL, object storage, Bunny Stream, and LiveKit remain unconfigured.

High gaps for the first release:

- Team invitation and membership screens.
- Studio and provider profile editors for the fields the public pages display.
- Attachment and deliverable download in the Vue workspace.
- Public display of reviews.
- Organization-manager access to the project workspace.
- Notification inbox.

Medium and later gaps are listed in the priority lists above. The development sequence is in section 9.

## 5. Security findings

**Critical**

- Payment status cannot be trusted from the browser. There is currently no server-side payment confirmation path at all.
- Financial records do not exist, so there is no append-only ledger, webhook idempotency, or refund authorization.
- Local `APP_DEBUG` remains true. Production must disable debug before any payment error can reach a client.
- Verification and reset links are still written to the local log because mail is `log`.

**High**

- API admins can manage every organization and project through `User::managesProject` and `managedOrganizationIds`.
- Conversation creation does not check that the participants share a project or assignment.
- Bunny playback can treat a self-set `showreel_video_id` as public without the media moderation record.
- Provider listing can include accounts that are not filtered by active status.
- Sanctum tokens are stored in `localStorage` or `sessionStorage`. Payment pages must keep the same XSS care and must never put gateway secrets in the frontend.

**Medium**

- Review creation policy returns true and relies on the service for enforcement.
- Project proposal lists and admin media lists are unpaginated.
- Filament has one admin role and no finance permission boundary.
- `ReviewPolicy::create` is broader than the service rule.

**Payment security requirements for the proposed design**

These controls are not implemented yet. They are required before Option B can go live.

- **Duplicate payment processing.** Each checkout request carries an idempotency key. The server creates at most one open payment intent per assignment. A second capture for the same assignment is rejected unless the first payment failed or was fully refunded under an explicit rule.
- **Unauthorized payment status changes.** Clients cannot set `captured`, `refunded`, or `paid_out`. Those statuses change only after server-side gateway verification or a verified webhook. Admin overrides, if ever allowed, write an audit log and a ledger adjustment.
- **Fake payment success requests.** Browser callbacks are verified with the gateway signature and then confirmed by fetching the payment from the gateway. Amount, currency, order id, and assignment id must match the local snapshot. A mismatched callback is rejected and logged.
- **Duplicate webhook processing.** The webhook handler stores the gateway event id before applying side effects. A repeated event returns success without posting the ledger again. Signature verification uses the raw body. Invalid signatures are rejected.
- **Unauthorized refund requests.** Refunds require the hiring manager of that assignment or a finance admin. The server checks remaining refundable amount. Sellers cannot refund a studio payment. Refund rows are added; original payment rows stay.
- **Incorrect commission calculations.** Commission is calculated on the server from the rule version stored on the commercial snapshot. The client cannot submit a commission or payable amount. Recalculation after capture is forbidden; corrections are adjustment entries.
- **Unauthorized payout modifications.** Sellers can read their payout status. They cannot mark a payout settled or change bank details without re-verification. Settlement status changes only from verified gateway settlement events or a logged admin reconciliation.
- **Auditability.** Payments, splits, refunds, payouts, invoices, webhook events, and ledger entries are retained. Application code must not silently overwrite amounts or delete financial history. Soft operational notes can be added; money facts stay append-only.

**Passed controls that payments must keep**

- Unverified users cannot post projects or proposals.
- Strangers cannot read another conversation or download another project's private attachment.
- Non-admins cannot approve media.
- Proposal acceptance is transactional.

## 6. Payment system architecture proposal

Option B means a studio pays inside RebbaStudio, the platform records commission, and the freelancer or team is paid through a marketplace settlement product. A standard Razorpay Checkout or Cashfree Payment Gateway order only collects money into the platform merchant account. It does not by itself onboard sellers, split funds, or settle a vendor.

### 6.1 Recommended flow

1. Proposal acceptance creates an assignment and an immutable commercial snapshot: payer user, payer organization, payee user or payee organization, currency, agreed amount in minor units, and the commission rule version in force at that moment.
2. The payee must already have an active seller account with the chosen gateway. Checkout is blocked until that onboarding status is active.
3. The hiring manager starts checkout for that assignment. The server creates a local payment intent and a gateway order for the snapshot amount. The client never chooses the amount.
4. The studio completes gateway checkout.
5. The browser success callback is treated as a hint only. The server verifies the gateway signature, fetches the payment from the gateway, and marks the local payment captured only when amount, currency, order id, and assignment match.
6. A signed webhook is the source of truth for capture, failure, refund, transfer, and settlement. Duplicate webhooks are ignored by gateway event id.
7. After capture, the platform creates the seller split or transfer for the payable amount. Commission stays with the platform merchant account.
8. Seller settlement follows the gateway schedule. RebbaStudio records payout status from settlement webhooks. It does not mark a payout paid because a user clicked a button.
9. Refunds and cancellations create reversing ledger entries. They do not edit or delete the original payment row.
10. A dispute freezes further payout changes until an admin records an outcome.

Hold-and-release timing is a business and gateway decision. Some marketplace products can delay transfer until delivery is accepted. That capability must be confirmed with the chosen gateway before implementation. Until it is confirmed, the design should keep capture, commission, seller payable, and seller settlement as separate statuses.

### 6.2 Component responsibilities

| Concern | Proposed behavior |
| --- | --- |
| Studio checkout | Server creates the order from the assignment snapshot. The studio pays that order only. |
| Gateway integration | One adapter interface with a Razorpay Route implementation or a Cashfree Easy Split implementation. Secrets stay on the server. |
| Seller onboarding | Freelancer or team submits KYC and bank details to the gateway. Local status mirrors gateway status. |
| Payment confirmation | Signature check, gateway fetch, amount match, then ledger post. |
| Commission | Calculated on the server from a stored rule version. No percentage is hardcoded in this audit. |
| Freelancer payable | Agreed amount minus the stored commission and any recorded gateway fee allocation decided by the business. |
| Payment status | Local state machine: created, pending, captured, failed, refunded, partially refunded, disputed. |
| Refunds and cancellations | Admin or authorized hiring manager requests a refund. Server calls the gateway and writes a reversing entry. |
| Disputes | Case record linked to assignment and payment. Payout changes stop while the case is open. |
| Payout tracking | Seller payable, transfer created, settled, failed, reversed. |
| Transaction history | Studio, seller, and admin can read their own ledger lines. |
| Invoices and receipts | Generated from captured payments. Numbers are sequential and never reused. |
| Admin finance dashboard | Captured volume, commission, pending payouts, refunds, disputes, and webhook failures. |
| Webhook verification | Reject unsigned or invalid payloads before any status change. |
| Idempotency | Unique keys for checkout attempt, gateway order, gateway payment, and webhook event. |
| Financial audit logs | Append-only events for every money state change, with actor, before/after status, and gateway ids. |

### 6.3 What must be decided outside this codebase

- Which gateway to contract.
- Whether the platform or the seller bears gateway fees.
- Commission rule and effective date.
- Whether payment is due at acceptance, at milestone, or after delivery approval.
- INR as the settlement currency, and how existing USD budget fields will be migrated.
- Refund window and cancellation rules.
- GST invoice requirements for the platform commission and for seller services.

## 7. Suggested database entities and relationships

These tables do not exist yet. They should be added later without rewriting historical marketplace rows. Money rows should be insert-only. Corrections should be new reversing rows.

| Entity | Purpose | Relationships |
| --- | --- | --- |
| `commission_rules` | Versioned commission definition and effective dates | Referenced by payment snapshots |
| `seller_accounts` | Local seller onboarding record for a user or organization | Belongs to user or organization; stores gateway seller id and KYC status |
| `assignment_commercials` | Immutable payable snapshot created at acceptance | Belongs to assignment; stores payer, payee, currency, agreed amount, commission rule id |
| `payment_intents` | One checkout attempt for an assignment | Belongs to assignment commercial; unique idempotency key |
| `payments` | Captured or failed gateway payment | Belongs to payment intent; unique gateway payment id |
| `payment_splits` | Seller payable and platform commission for a payment | Belongs to payment and seller account |
| `payouts` | Seller settlement tracking | Belongs to seller account and payment split |
| `refunds` | Refund requests and gateway refund ids | Belongs to payment; never deletes the payment |
| `disputes` | Marketplace or gateway dispute case | Belongs to assignment and payment |
| `invoices` | Receipt or tax invoice header | Belongs to payment |
| `invoice_lines` | Invoice amounts | Belongs to invoice |
| `ledger_entries` | Append-only financial movements | References payment, split, refund, or payout |
| `webhook_events` | Raw verified webhook receipt and processing result | Unique gateway event id |
| `financial_audit_logs` | Who changed a financial status and why | References the affected financial row |

Suggested constraints:

- One active commercial snapshot per assignment.
- Unique gateway order id, payment id, refund id, and webhook event id.
- Ledger entries cannot be updated or deleted by application code.
- Amounts stored as integer minor units.
- Currency stored on every money row.

## 8. Payment gateway comparison

Ordinary checkout is not marketplace settlement. Both products below are marketplace products and still need merchant approval, KYC, and sandbox verification.

| Topic | Razorpay Route | Cashfree Easy Split |
| --- | --- | --- |
| Role | Split captured payments to Linked Accounts | Split marketplace collections to vendors |
| Seller onboarding | Linked Account, stakeholder, Route product configuration, bank account, KYC | Vendor create, bank or UPI details, KYC documents, vendor status workflow |
| Documented KYC examples | PAN and bank account for individuals; business PAN, GST, and bank account for companies | Individual or business KYC documents; bank validation states such as `IN_BANK_VALIDATION`, `IN_KYC_REVIEW`, `ACTIVE` |
| Split timing | Transfers on order creation, from a captured payment, or direct transfer from balance | Split at order level, or Split After Payment after a successful payment. Cashfree docs say to wait about 2 minutes after payment success before calling Split After Payment |
| Settlement | Route docs say Linked Account settlements take 2 working days | Vendor settlement schedule is chosen at vendor onboarding; settlement webhooks report initiated, success, failed, and reversed |
| Refunds | Route docs say a transfer cannot be requested after a refund is initiated; linked accounts can process refunds from balance or refund credits | Easy Split overview says customer refunds adjust vendor settlements |
| Webhooks | `transfer.processed`, `transfer.failed`, `settlement.processed`, Route KYC status events. Signature is HMAC-SHA256 of the raw body in `X-Razorpay-Signature` using the webhook secret | Payment webhooks plus vendor settlement and vendor status webhooks. Signature is Base64 HMAC-SHA256 of `timestamp + rawBody` using the client secret, compared with `x-webhook-signature` |
| Checkout confirmation | Browser returns order id, payment id, and signature. Server must verify HMAC of `order_id|payment_id` with the API key secret, using the order id stored by RebbaStudio | Server must confirm payment through Cashfree APIs and verified webhooks. Browser success is not sufficient |
| Currency | Route order docs require INR | Confirm INR support and account configuration during onboarding |
| Enablement | Route must be available on the Razorpay account | Easy Split must be enabled. Production enablement is through the account manager; sandbox can be enabled for testing |
| Needs external verification | Live KYC rules, fees, hold or delayed transfer support, refund reversal behavior, dashboard access for sellers, and webhook retry policy | Same list, plus whether production Easy Split is approved for this marketplace model |

Neither product was tested. No sandbox keys were created. Fees, settlement timing, and KYC acceptance for freelancers versus studios must be confirmed with the gateway before implementation.

Sources reviewed:

- https://razorpay.com/docs/payments/route/integration-guide
- https://razorpay.com/docs/payments/route/linked-account
- https://razorpay.com/docs/webhooks/route
- https://razorpay.com/docs/webhooks/validate-test
- https://razorpay.com/docs/developer-tools/integrations/standard-checkout
- https://www.cashfree.com/docs/payments/split/overview
- https://www.cashfree.com/docs/payments/split/vendor/add
- https://www.cashfree.com/docs/api-reference/payments/latest/easy-split/split-after-payment
- https://www.cashfree.com/docs/api-reference/payments/latest/webhooks/signature-verification
- https://www.cashfree.com/docs/api-reference/payments/latest/split/webhooks/vendor-settlement-webhooks

## 9. Recommended development sequence

1. Freeze assignment commercial terms: require a negotiated amount, store payer, payee, currency, and amount on acceptance, and stop falling back to an unstated project maximum.
2. Add seller onboarding records and a payout-profile screen. Do not collect live KYC until a gateway sandbox account exists.
3. Choose Razorpay Route or Cashfree Easy Split after merchant verification, then implement one gateway adapter in sandbox.
4. Add checkout, server-side confirmation, webhook verification, and idempotent capture.
5. Add commission calculation from a stored rule, seller payable, and payout tracking.
6. Add refunds, cancellations, disputes, invoices, and the admin finance dashboard.
7. In parallel with payments, close the first-release workflow gaps: inbox, attachment download, profile editors, invitation accept, and public reviews.
8. Only after those paths work in sandbox, repeat the production configuration work from Phase 6.

## 10. Testing requirements

Payment tests must use gateway sandbox or fakes. They must not use live credentials in the repository.

Required automated cases:

- Checkout uses the assignment snapshot amount and ignores a client-supplied amount.
- Unverified signature or mismatched amount does not capture.
- Duplicate checkout and duplicate webhook do not create a second capture or second ledger post.
- Seller without active KYC cannot be paid.
- Commission uses the stored rule version.
- Refund cannot exceed the captured amount and cannot be requested by the seller.
- Open dispute blocks payout status changes.
- Financial rows cannot be deleted through the API.
- Studio, seller, and unrelated user see only the transactions they are allowed to see.
- Webhook with an invalid signature is rejected.

Existing marketplace tests should remain green. New workflow tests should cover invitation accept, conversation authorization, notification read, review listing, and attachment download from the authenticated client.

Manual sandbox checks, after credentials exist:

- Seller onboarding success and KYC failure.
- Successful checkout and failed checkout.
- Webhook retry.
- Refund and settlement status updates.
- Invoice contents match the ledger.

## 11. Remaining deployment blockers

These still block a public paid launch:

1. `APP_ENV`, `APP_DEBUG`, HTTPS URLs, MySQL, real mail, queue worker, media disk, Bunny Stream, and LiveKit are not production-configured.
2. Inbox delivery of verification mail is untested.
3. Local database has 0 administrators.
4. Privacy and Terms are not counsel-reviewed.
5. Wasabi or S3 credentials are empty and untested.
6. No payment gateway account, webhook secret, or seller onboarding path exists.
7. No dispute, refund, invoice, or finance admin workflow exists.
8. The Vue app still lacks inbox, invitation, and payment screens.
9. Render deployment has not started and should not start from this audit.

## 12. Final Phase 7 readiness verdict

**NOT READY**

The marketplace can demonstrate discovery, proposals, assignment, delivery, and review. It cannot yet operate as a paid marketplace. Option B is unimplemented, and several supporting workflows are API-only or incomplete in the Vue app.

**First implementation task for Phase 7:** freeze the commercial terms at proposal acceptance. Require the negotiated amount, store payer, payee, currency, and agreed amount on the assignment, and stop pricing accepted work from an omitted estimate. Payment checkout, commission, and payout all depend on that snapshot.
