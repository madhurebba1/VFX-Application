# Marketplace dashboards

This note records the dashboard, public team, and administration work added to the existing RebbaStudio application. It does not replace the payment, media, or authentication architecture.

## What was already present

The public website, Sanctum authentication, project/proposal/assignment APIs, deliverable review, messaging, notifications, media review, and the payment foundation were already in the repository. Dashboards, team public pages, and several management endpoints were missing.

## Account dashboards

Signed-in users land on `/dashboard`. Navigation is account-specific:

- Freelancer: overview, profile, services, portfolio, showreels, projects, proposals, assignments, deliverables, invitations, messages, notifications, settings.
- Independent team: team overview, team profile, members, invitations, plus the provider workflow.
- VFX studio: studio overview, profile, verification, members, invitations, provider workflow, projects, production, payments.
- Production company: company overview, profile, projects, freelancer/team/studio discovery, proposals, assignments, deliverables, payments, messages, notifications, settings.
- Administrator: overview and a link to Filament at `/admin`.

Dashboard screens call the existing `/api/v1` client. They do not invent projects, proposals, assignments, or payments.

## Public team pages

- `/teams` lists independent teams from `GET /api/v1/organizations?type=independent_team`.
- `/teams/{slug}` loads `GET /api/v1/organizations/{slug}` and rejects non-team organizations.

## New or completed API routes

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/dashboard` | Account-scoped counts and recent notifications. |
| GET/POST/PATCH/DELETE | `/api/v1/provider-services` | Provider service listings. |
| GET/PUT/PATCH/DELETE | `/api/v1/portfolios` | Owner portfolio management. Unpublished items stay private. |
| GET | `/api/v1/organizations/{organization}/members` | Membership list for managers. |
| PATCH/DELETE | `/api/v1/organizations/{organization}/members/{member}` | Role change and removal. Owners cannot be removed here. |
| GET/POST/DELETE | `/api/v1/organizations/{organization}/invitations` | Invitation list, create, revoke. |
| GET | `/api/v1/invitations` | Open invitations for the signed-in email. |
| POST | `/api/v1/invitations/{token}/decline` | Decline an invitation. |
| GET | `/api/v1/payments` | Payment records for authorized parties. Platform admins receive 403. |
| POST | `/api/v1/notifications/read-all` | Mark notifications read. |
| POST | `/api/v1/projects/{project}/reopen` | Reopen a cancelled project with no assignment as a draft. |
| GET | `/api/v1/messages/{message}/attachment` | Download a private conversation attachment. |

Public catalog routes now resolve a Sanctum bearer token when one is present, so owners can list draft projects with `GET /api/v1/projects?mine=1`.

## Database

Forward-only migrations:

- `2026_12_23_120000_extend_dashboard_marketplace_fields.php` adds listing publication fields, portfolio category/publication, and invitation decline/revoke timestamps.
- `2026_12_23_150000_add_message_attachments.php` adds private attachment columns on `messages`.

Do not run `migrate:fresh`. Existing SQLite or MySQL rows stay in place.

## Administration

Filament remains the only admin panel. Marketplace resources stay limited to administrators. Finance resources stay limited to finance administrators. New screens cover disputes, refunds, payouts, transfers, commission rules, assignment and payment audit logs, contact messages, portfolio moderation, and provider listing moderation.

## Safety

- Payment capture stays in the existing foundation/fake adapter until a live gateway is configured and verified.
- Showreels and images stay unpublished until the existing review workflow approves them.
- Conversation attachments use the private media store and are downloadable only by conversation participants.
- No sample financial records are created by the dashboards.

## Local verification on this machine

- PHPUnit: 120 tests passed.
- Frontend: `npm run build` succeeded.
- Browser: public home, teams, team profile, freelancer dashboard, production dashboard, and studio dashboard were exercised against this repository.
- Live SMTP, Razorpay, Wasabi, Bunny Stream, LiveKit, Redis, and MySQL remain unverified until those services are configured.
