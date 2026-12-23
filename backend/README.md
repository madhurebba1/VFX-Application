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

Signed-in marketplace work uses `/dashboard` in the Vue app. Dashboard counts come from `GET /api/v1/dashboard`.

Local development uses SMTP. `.env.example` leaves `MAIL_HOST`, `MAIL_USERNAME`, and `MAIL_PASSWORD` empty so the project owner can enter them in the local `.env` only. `MAIL_FROM_ADDRESS` is a placeholder until that SMTP account's from address is known. Do not commit `.env`. Do not put SMTP credentials in frontend code, API responses, logs, or git.

Set these values in `backend/.env`:

```env
MAIL_MAILER=smtp
MAIL_SCHEME=
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=noreply@example.com
MAIL_FROM_NAME="${APP_NAME}"
MAIL_TIMEOUT=15
QUEUE_CONNECTION=database
```

Fill `MAIL_HOST`, `MAIL_USERNAME`, and `MAIL_PASSWORD` with the SMTP account supplied by the project owner. Replace `MAIL_FROM_ADDRESS` with the from address of that account. Use `MAIL_PORT=587` for STARTTLS. Use `MAIL_PORT=465` and `MAIL_SCHEME=smtps` when the provider requires implicit TLS. `MAIL_MAILER=log` still writes messages to `storage/logs/laravel.log` and does not deliver them to an inbox.

Registration queues `VerifyEmailNotification` and returns before SMTP runs. Keep a worker running in a second terminal:

```powershell
& $php artisan queue:work
```

A queued job is not a delivered email. Inbox delivery happens only after the worker sends the message through SMTP. If SMTP is unreachable or credentials are empty, the job is retried and then stored in `failed_jobs`. The account stays unverified, and the user can resend the verification email.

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

## Production configuration

Do not put real credentials in this file or in git. Set these on the deployment host.

| Setting | Production requirement |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false`. The example file uses `true` only for local debugging. |
| `APP_KEY` | Generated on the server with `php artisan key:generate`. |
| `APP_URL` | Public HTTPS API origin. Signed verification links are built from this value. |
| `FRONTEND_URL` | Public HTTPS origin of the Vue app. Browser verification redirects use `{FRONTEND_URL}/verify-email`. Locally this is `http://localhost:5173` when Vite is opened there. |
| Database | MySQL 8 with `DB_CONNECTION=mysql` and a dedicated user. The checked-in local `.env` may still use SQLite until that database exists. Do not run `migrate:fresh`. |
| Payments | `PAYMENT_PROVIDER=fake` is allowed only when `APP_ENV` is `local` or `testing`. Production must not set the fake adapter. Leave `PAYMENT_PROVIDER` empty until a live adapter exists. No gateway credentials belong in this repository. |
| Mail | `MAIL_MAILER=smtp` plus host, port, username, password, and from address from the mail provider. Keep those values in the host environment, never in git. `log` writes messages to `storage/logs/laravel.log` and does not deliver to an inbox. |
| Queue | `QUEUE_CONNECTION=database` or `redis`. A worker must be running. Registration returns before SMTP delivery. If the queue job fails, the account still exists and the user can resend verification. |
| Media | `MEDIA_DISK=local` stores files on the app disk. Wasabi or S3 needs the matching keys, region, bucket, and endpoint. Empty credentials were not tested against a live bucket. |
| Bunny Stream | `BUNNY_STREAM_API_KEY`, `BUNNY_STREAM_LIBRARY_ID`, `BUNNY_STREAM_TOKEN_KEY`, and `BUNNY_STREAM_CDN_HOSTNAME`. Playback stays unavailable until those values exist. |
| LiveKit | `LIVEKIT_URL`, `LIVEKIT_API_KEY`, and `LIVEKIT_API_SECRET`. Token issue stays unavailable until those values exist. |
| YouTube | PHP must verify TLS. This app uses `resources/certs/cacert.pem` when `curl.cainfo` and `openssl.cafile` are empty. Do not disable SSL verification. |
| Admin | Set `ADMIN_EMAIL` and `ADMIN_PASSWORD`, then run `php artisan db:seed` so Filament has an administrator. The password is hashed and is not written into git. |

After the production values are set, cache config, routes, and views. Run a queue worker:

```powershell
& $php artisan queue:work
```

## Email verification

Registration queues `VerifyEmailNotification` after the account transaction commits. The signed link expires after 60 minutes. With `MAIL_MAILER=smtp` and a running worker, that message is sent to the registered inbox.

`APP_URL` must include the API port (`http://127.0.0.1:8000` for `php artisan serve`). Opening the link marks the account verified and redirects to `{FRONTEND_URL}/verify-email`.

If `QUEUE_CONNECTION=database`, the message stays in the `jobs` table until a worker runs:

```powershell
& $php artisan queue:work
```

To process only the jobs already waiting, then exit:

```powershell
& $php artisan queue:work --stop-when-empty
```

After SMTP credentials are in `.env` and the worker is running, register with an inbox you can open. Confirm the message subject is `Verify your RebbaStudio email`, then open the signed link. The account stays unverified until that link is used. An expired or altered link redirects to `{FRONTEND_URL}/verify-email` with `status=expired` or `status=invalid`. Signed-in users can resend from the verification page, which calls `POST /api/v1/auth/email/verification-notification`. A failed queue or mail attempt does not roll back the account. Unverified accounts receive 403 on protected marketplace actions.

PHPUnit keeps `MAIL_MAILER=array` and `QUEUE_CONNECTION=sync` so tests never send real mail. Email delivery tests switch the queue to `database` and assert that a stored job is not treated as delivered.

OpenAPI: `backend/docs/openapi.yaml`.

## Integrations

None of these are live until credentials are present. Secrets stay on the server.

- Media: `MEDIA_DISK=local` stores private files. Set `MEDIA_DISK=s3` plus `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, and `AWS_BUCKET` for S3. For Wasabi, also set `AWS_ENDPOINT` and `AWS_USE_PATH_STYLE_ENDPOINT=true`.
- Bunny Stream: `BUNNY_STREAM_API_KEY`, `BUNNY_STREAM_LIBRARY_ID`, and `BUNNY_STREAM_TOKEN_KEY`. Playback tokens are signed only for a video id stored on a provider or studio profile.
- LiveKit: `LIVEKIT_URL`, `LIVEKIT_API_KEY`, and `LIVEKIT_API_SECRET`. Tokens are issued only to an assignment or conversation participant.

Messaging is an HTTP API with queued email notifications. It is not a realtime socket.

## CORS and Sanctum

`CORS_ALLOWED_ORIGINS` defaults to the Vite origins on ports 5173 and 5174 for both `localhost` and `127.0.0.1`. The Vue app authenticates with Sanctum bearer tokens, so API requests do not use cookie sessions or `/sanctum/csrf-cookie`. Filament keeps CSRF protection on `/admin`. The frontend should set `VITE_API_BASE_URL` when it is ready to call this API.
