# RebbaStudio API

Laravel 12 API and Filament 3 admin panel for the RebbaStudio VFX marketplace. The Vue application in `frontend/` calls `/api/v1` with a Sanctum bearer token.

Tagline: Create Beyond Reality.

## Stack

- PHP 8.3 and Laravel 12.77
- Filament 3.3.62 at `/admin`
- Laravel Sanctum bearer tokens
- MySQL 8 for the application database
- SQLite in memory for PHPUnit
- Redis is optional. Until a Redis server exists, cache, queue, and session use the database drivers.

## Local tools on this machine

PHP and Composer are not on `PATH`. Use these binaries:

```powershell
$php = "$env:LOCALAPPDATA\Programs\php-8.3.37\php.exe"
$composer = "$env:LOCALAPPDATA\Programs\php-8.3.37\composer.phar"
```

PHP needs `intl` and `gd` enabled. They are enabled in that PHP install. MySQL Server 8.0.43 is installed (`MySQL80` is running). No application database user was created, and no password is stored in this repository. Redis is not installed, so leave `CACHE_STORE`, `QUEUE_CONNECTION`, and `SESSION_DRIVER` on `database`.

## Configure

```powershell
cd backend
copy .env.example .env
& $php artisan key:generate
```

Set `DB_USERNAME` and `DB_PASSWORD` in `.env` for a MySQL database named `rebbastudio`. Do not commit `.env`.

The checked-in local `.env` currently uses SQLite so the app can boot before MySQL credentials exist. PHPUnit always uses SQLite `:memory:` and does not read those credentials.

Create the MySQL database in your own client, then:

```powershell
& $php artisan migrate
& $php artisan db:seed
```

`db:seed` loads the 12 VFX categories and one service page per category. An administrator is created only when `ADMIN_EMAIL` and `ADMIN_PASSWORD` are set. The password is hashed by the user model and is never written into git.

## Run

```powershell
& $php artisan serve
```

API base: `http://127.0.0.1:8000/api/v1`

Health check: `http://127.0.0.1:8000/up`

Admin panel: `http://127.0.0.1:8000/admin`

Local mail uses `MAIL_MAILER=log`. Registration writes the verification link to `storage/logs/laravel.log`. Open that link to verify the account. Real inbox delivery was not tested.

To send through SMTP, set these in `.env` and do not commit them:

```env
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_FROM_ADDRESS=hello@example.com
MAIL_FROM_NAME="${APP_NAME}"
```

Process the queue when notification mail should leave the log driver:

```powershell
& $php artisan queue:work
```

## Tests

```powershell
& $php artisan test
```

The suite covers registration, login, logout, auth middleware, capability checks, profile updates, project creation, draft visibility, duplicate proposals, proposal acceptance, assignment creation, deliverable submission and approval, reviews, admin authorization, image storage, YouTube link review, and manual video publication. Integration tests assert that S3, Bunny Stream, and LiveKit refuse to run when credentials are empty. Image tests use the fake `wasabi` disk.

## Media

Wasabi stores images. Set `WASABI_ACCESS_KEY_ID`, `WASABI_SECRET_ACCESS_KEY`, `WASABI_DEFAULT_REGION`, `WASABI_BUCKET`, `WASABI_ENDPOINT`, and `WASABI_USE_PATH_STYLE_ENDPOINT` in `.env`. Do not commit those values. Live Wasabi uploads stay untested until those credentials exist.

Showreel videos use one of two submissions: an existing YouTube URL, or a private local upload for admin review and manual publication on the official channel. See `docs/media/media-storage-and-video.md`.

Keep `backend/database/database.sqlite` until MySQL has been verified. Do not copy SQLite rows into MySQL until that copy is planned separately.

## Account model

Account type and capabilities are separate columns.

| Account type | Default `can_hire` | Default `can_provide_services` |
|---|---|---|
| `freelancer` | no | yes |
| `independent_team` | no | yes |
| `vfx_studio` | yes | yes |
| `production_company` | yes | chosen at registration |
| `admin` | no | no |

Public registration accepts the frontend aliases `team`, `studio`, and `production` and stores the enum values above. Administrator accounts are not created through the public API. Policies authorize with the capability flags and organization membership.

## API

Versioned routes live under `/api/v1`. Responses use `{ "data", "message" }`. Validation errors use Laravel's 422 shape with `errors`. Conflicts return 409. A missing external integration returns 503 and names the variables that are empty.

Money is stored in minor units and returned as dollars.

The Vue client uses the versioned `/api/v1` routes. Legacy array routes remain at `GET /api/talent`, `/api/studios`, `/api/projects`, `/api/services`, and `POST /api/contact`.

The seeded animation category slug is `animation`.

## Email verification

Registration queues `VerifyEmailNotification`. With `MAIL_MAILER=log`, that message is written to `backend/storage/logs/laravel.log` and is not sent to an outside mailbox.

`APP_URL` must include the API port (`http://127.0.0.1:8000` for `php artisan serve`). The signed link in the log points at that host. Opening it marks the account verified and redirects to `{FRONTEND_URL}/verify-email`.

If `QUEUE_CONNECTION=database`, the message stays in the `jobs` table until a worker runs:

```powershell
& $php artisan queue:work --stop-when-empty
```

`QUEUE_CONNECTION=sync` writes the log entry during registration. Search the log for `Verify your RebbaStudio email`. An expired or altered link redirects to the same page with `status=expired` or `status=invalid`. Signed-in users can resend from the notice in the Vue app, which calls `POST /api/v1/auth/email/verification-notification`. Unverified accounts receive 403 on protected marketplace actions.

OpenAPI: `backend/docs/openapi.yaml`.

## Integrations

None of these are live until credentials are present. Secrets stay on the server.

- Media: `MEDIA_DISK=local` stores private files. Set `MEDIA_DISK=s3` plus `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, and `AWS_BUCKET` for S3. For Wasabi, also set `AWS_ENDPOINT` and `AWS_USE_PATH_STYLE_ENDPOINT=true`.
- Bunny Stream: `BUNNY_STREAM_API_KEY`, `BUNNY_STREAM_LIBRARY_ID`, and `BUNNY_STREAM_TOKEN_KEY`. Playback tokens are signed only for a video id stored on a provider or studio profile.
- LiveKit: `LIVEKIT_URL`, `LIVEKIT_API_KEY`, and `LIVEKIT_API_SECRET`. Tokens are issued only to an assignment or conversation participant.

Messaging is an HTTP API with queued email notifications. It is not a realtime socket.

## CORS and Sanctum

`CORS_ALLOWED_ORIGINS` defaults to the Vite origin `http://localhost:5173`. `SANCTUM_STATEFUL_DOMAINS` includes that origin for a later cookie session. Bearer tokens work without that cookie. The frontend should set `VITE_API_BASE_URL` when it is ready to call this API.
