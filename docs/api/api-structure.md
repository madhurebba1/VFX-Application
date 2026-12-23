# API structure

Status: implemented under `/api/v1`. The route list below is the contract the Laravel controllers follow. Legacy catalog reads for the existing Vue client are also registered at `/api/talent`, `/api/studios`, `/api/projects`, `/api/services`, and `POST /api/contact`. Those legacy reads return a JSON array. Versioned routes return `{ "data", "message" }`.

Base path: `/api/v1`. All responses are JSON. Sanctum authenticates with `Authorization: Bearer`. Public catalog reads do not require a token.

## Media

- `POST /api/v1/media` submits an image, a YouTube URL, or a private video upload.
- `GET /api/v1/media/my` lists the signed-in owner's media.
- `GET /api/v1/media/{id}` returns one item the caller may view.
- `PUT /api/v1/media/{id}` updates the owner's YouTube link and returns it to review.
- `DELETE /api/v1/media/{id}` removes an unpublished item or requests removal of a published video.
- `GET /api/v1/providers/{slug}/media` and `GET /api/v1/studios/{slug}/media` return public approved or published media.
- Admin routes under `/api/v1/admin/media` approve, reject, record publication, and remove. Publication recording does not call the YouTube API.

## Envelope

```json
{ "data": {}, "message": null }
```

Validation errors use Laravel's shape and HTTP 422:

```json
{ "message": "The maximum budget must be at least the minimum.", "errors": { "budget_max": ["The maximum budget must be at least the minimum."] } }
```

| Status | When |
|---|---|
| 200 | Read or update. |
| 201 | Create. |
| 204 | Delete. |
| 401 | Missing or invalid token. |
| 403 | Authenticated, capability or policy denied. |
| 404 | Unknown id or slug. |
| 409 | Duplicate proposal or illegal status change. |
| 422 | Form request failed. |

## Routes

Auth:

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/auth/register` | public | Create user, optional organization, capability flags. |
| POST | `/auth/login` | public | Issue a Sanctum token. |
| POST | `/auth/logout` | token | Revoke the current token. |
| GET | `/auth/user` | token | Current user, account type, capabilities. |

Users and profiles:

| Method | Path | Auth |
|---|---|---|
| GET | `/users/{user}` | token, self or admin |
| PATCH | `/users/{user}` | token, self |
| GET | `/providers` | public |
| GET | `/providers/{user}` | public |
| PUT | `/provider-profile` | token, `can_provide_services` |
| GET | `/organizations` | public |
| POST | `/organizations` | token |
| GET | `/organizations/{organization}` | public |
| GET | `/studios` | public |
| GET | `/studios/{organization}` | public |
| PUT | `/studios/{organization}` | token, organization member |

Catalog:

| Method | Path | Auth |
|---|---|---|
| GET | `/categories` | public |
| GET | `/services` | public |
| GET | `/services/{service}` | public |

Projects and hiring:

| Method | Path | Auth |
|---|---|---|
| GET | `/projects` | public |
| POST | `/projects` | token, `can_hire` |
| GET | `/projects/{project}` | public when open |
| PATCH | `/projects/{project}` | token, owner or org admin |
| POST | `/projects/{project}/attachments` | token, owner |
| GET | `/projects/{project}/proposals` | token, owner or org admin |
| POST | `/projects/{project}/proposals` | token, `can_provide_services` |
| PATCH | `/proposals/{proposal}` | token, author or project owner |
| GET | `/assignments` | token, participant |
| PATCH | `/assignments/{assignment}` | token, project owner |
| POST | `/assignments/{assignment}/deliverables` | token, assignee |

Portfolio, reviews, messages:

| Method | Path | Auth |
|---|---|---|
| GET | `/portfolios/{portfolio}` | public |
| PUT | `/portfolios` | token, provider or studio member |
| POST | `/reviews` | token, project participant |
| GET | `/conversations` | token, participant |
| POST | `/conversations` | token |
| GET | `/conversations/{conversation}/messages` | token, participant |
| POST | `/conversations/{conversation}/messages` | token, participant |
| GET | `/notifications` | token |
| PATCH | `/notifications/{notification}` | token, notifiable |
| POST | `/notifications/read-all` | token |
| GET | `/dashboard` | token |
| GET/POST/PATCH/DELETE | `/provider-services` | token, provider |
| GET/PUT/PATCH/DELETE | `/portfolios` | token, owner |
| GET | `/payments` | token, participant or finance admin |
| POST | `/projects/{project}/reopen` | token, owner |
| GET | `/messages/{message}/attachment` | token, conversation participant |

Contact:

| Method | Path | Auth |
|---|---|---|
| POST | `/contact` | public |

## Controller map

Files under `app/Http/Controllers/Api/V1` when the module is implemented:

`Auth/RegisterController`, `Auth/LoginController`, `Auth/LogoutController`, `UserController`, `ProviderController`, `OrganizationController`, `StudioController`, `ProjectController`, `ProposalController`, `AssignmentController`, `PortfolioController`, `CategoryController`, `ServiceController`, `ReviewController`, `MessageController`, `NotificationController`, `ContactController`.

Each write method type-hints a form request in `app/Http/Requests/Api/V1` and returns a resource from `app/Http/Resources/Api/V1`.

## Frontend alignment

The Vue preview currently stores registration, projects, and proposals in the browser. When `VITE_API_BASE_URL` is set, the client should send the same fields to these routes. Account type names on the wire are the backend enums, not the short frontend ids `team`, `studio`, and `production`.

These routes are registered. Account type names on the wire are the backend enums. The Vue preview still uses short ids `team`, `studio`, and `production`; registration accepts those aliases and stores `independent_team`, `vfx_studio`, and `production_company`. The frontend category slug `3d-animation` is not seeded. The API category is `animation` (“Animation”). Do not change the Vue app until that mapping is approved.
