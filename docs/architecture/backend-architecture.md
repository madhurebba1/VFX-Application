# Backend architecture

Status: the Laravel application in `backend/` implements this design. Laravel 12.77 with Filament 3.3.62 and Sanctum 4. The Vue frontend was not modified.

## Boundaries

`frontend/` stays the Vue 3 client. `backend/` will be a Laravel application that exposes a versioned REST API and a separate Filament admin panel. The client calls `/api/v1`. Filament is not part of that API.

Business decisions sit in service classes. Controllers validate input through form requests, authorize through policies, call one service, and return an API resource. Policies and gates read account capabilities. They do not treat the account-type name as the permission.

## Stack

| Concern | Choice |
|---|---|
| Application | Laravel 11 or 12 |
| Language | PHP 8.3 |
| Admin | Filament 3.x |
| Database | MySQL 8 |
| Cache, queues, sessions | Redis 7 |
| API tokens | Laravel Sanctum |
| Authorization | Policies and gates |
| Object storage | S3-compatible disk, planned for AWS S3 or Wasabi. Not installed. |
| Protected video | Bunny Stream DRM, planned. Not installed. |
| Realtime rooms | LiveKit WebRTC SFU, planned. Not installed. |

Payment, Bunny, LiveKit, and the S3 SDK are out of this foundation. The media service directory stays absent until that work is approved.

## Account model

`account_type` and the two capability flags are separate columns.

| Account type | Typical hire | Typical provide | Notes |
|---|---|---|---|
| `freelancer` | off | on | May be granted hire later. Code checks `can_hire`. |
| `independent_team` | either | either | Both flags are stored. A team may do both. |
| `vfx_studio` | on | on | A studio must be able to hire and provide services. |
| `production_company` | on | optional | Hire is required. Providing services is optional. |
| `admin` | off | off | Admin panel only. Marketplace actions still check capabilities. |

Frontend preview values map as follows when the API is connected: `team` → `independent_team`, `studio` → `vfx_studio`, `production` → `production_company`. `freelancer` is unchanged. `admin` exists only on the backend.

Authorization examples that policies must implement later:

- Posting a project requires `can_hire`.
- Submitting a proposal requires `can_provide_services`.
- Editing a studio profile requires membership in that organization, not merely `account_type = vfx_studio`.
- Opening Filament requires `account_type = admin`. A studio account cannot reach the panel by holding both capabilities.

## Modules

Each module gets a service namespace under `app/Services` when its behavior is implemented. The foundation does not add those classes yet.

| Module | Service namespace | HTTP surface | Admin surface |
|---|---|---|---|
| Authentication and users | `Services/Auth`, `Services/User` | `/api/v1/auth`, `/api/v1/users` | User resource |
| Providers | `Services/Provider` | `/api/v1/providers` | Provider oversight |
| Organizations and studios | `Services/Studio` | `/api/v1/organizations`, `/api/v1/studios` | Organization resource |
| Projects | `Services/Project` | `/api/v1/projects` | Moderation |
| Categories and services | inside project/catalog services | `/api/v1/categories`, `/api/v1/services` | Catalog resources |
| Proposals | `Services/Proposal` | nested under projects | Oversight |
| Assignments | `Services/Assignment` | `/api/v1/assignments` | Oversight |
| Portfolio and media | `Services/Media` | `/api/v1/portfolios` | Media reports |
| Reviews | inside assignment/project services | `/api/v1/reviews` | Reports |
| Messaging and notifications | `Services/Notification` | `/api/v1/conversations`, `/api/v1/notifications` | Not a user inbox |
| Administration | Filament | `/admin` | Panel |

`app/Services/Payment` and `app/Services/Video` are named in the target tree and stay uncreated until payments and Bunny/LiveKit are in scope.

## Directory roles

| Path | Role |
|---|---|
| `app/Enums` | Closed sets: account type, user status, project status, proposal status, assignment status. |
| `app/Http/Controllers/Api/V1` | One controller per resource. No queries and no permission rules beyond calling a policy. |
| `app/Http/Requests/Api/V1` | Form requests. One request class per write action. |
| `app/Http/Resources/Api/V1` | JSON shapes returned to the Vue client. |
| `app/Http/Middleware` | Sanctum, JSON forcing, and an admin guard for Filament. |
| `app/Models` | Eloquent relationships and casts. No HTTP. |
| `app/Policies` | `ProjectPolicy`, `ProposalPolicy`, `AssignmentPolicy`, `ProfilePolicy`. |
| `app/Services` | Create, update, and transition operations. |
| `app/Jobs` | Later: media processing and notification fan-out. |
| `app/Notifications` | Later: Laravel notification classes. The table is the framework `notifications` table. |
| `app/Filament` | Admin resources, pages, widgets, and clusters. No marketplace user session. |
| `routes/api.php` | `/api/v1` groups only. |
| `database/migrations` | Schema from `docs/database/database-design.md`. |
| `tests/Feature` | Auth, projects, proposals, profiles, admin. |
| `tests/Unit` | Policy and service rules that do not need HTTP. |

## HTTP responses

Successful reads return `200` with `{ "data": ... }`. Creates return `201`. Accepted async work returns `202`. Deletes return `204`. Validation returns `422` with `{ "message", "errors" }`. Unauthenticated is `401`. Forbidden is `403`. Missing records are `404`. Conflicts, such as a second proposal from the same provider on one project, are `409`.

## Admin panel

Filament is mounted at `/admin` and uses a guard that allows only `account_type = admin`. Sanctum tokens used by the Vue app do not authenticate the panel. The panel will later cover users, organizations, project moderation, categories, services, proposals, reviews, and platform counts. Those resources are not part of this foundation.

## What is intentionally absent

- Controllers, models, migrations, and policies as files. They require a generated Laravel app.
- A login endpoint that accepts any password. That would be fake production authentication.
- Seeded admin credentials.
- Payment, S3, Bunny, and LiveKit packages.
