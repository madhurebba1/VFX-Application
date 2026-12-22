# Development setup

Checked on this machine on 16 December 2026.

| Requirement | Result |
|---|---|
| PHP 8.3 | PHP 8.3.37 NTS at `%LOCALAPPDATA%\Programs\php-8.3.37\php.exe`. `intl` and `gd` are enabled because Filament requires them. |
| Composer 2 | Composer 2.11.4 phar next to that PHP binary. It is not on `PATH`. |
| Laravel | Laravel 12.77 in `backend/`. |
| Filament 3 | `filament/filament` v3.3.62. The admin panel is `/admin`. |
| Sanctum | `laravel/sanctum` v4. |
| MySQL 8 | Installed. `mysql.exe` reports `Ver 8.0.43`. Windows service `MySQL80` is running. A second service, `MySQL267`, is also running. Root login without a password was denied, so the `rebbastudio` database was not created in this phase. The SQLite file remains the local backup. |
| Redis 7 | No Redis service is installed. |
| Frontend | Present in `frontend/`. Showreel submission is at `/media`. |

## What has to be true before `composer create-project`

1. A PHP 8.3 executable that this machine allows to start.
2. Extensions: `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, plus the built-ins `ctype`, `dom`, `filter`, `hash`, `pcre`, `session`, `tokenizer`, and `xml`.
3. Composer 2 on `PATH`.
4. A MySQL 8 database, created locally, for example `rebbastudio`.
5. Redis 7 listening on `127.0.0.1:6379` when queue, cache, or session drivers are switched to `redis`. Until Redis exists, local `.env` should keep `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, and `SESSION_DRIVER=database`.

Do not commit `.env`. Do not put database passwords, `APP_KEY`, SMTP credentials, S3 keys, Bunny keys, or LiveKit keys in documentation or in git.

## Commands after the runtime exists

From the repository root:

```powershell
composer create-project laravel/laravel:^12.0 backend
cd backend
composer require laravel/sanctum:^4.0
php artisan install:api
composer require filament/filament:"^3.3" -W
php artisan filament:install --panels --no-interaction
php artisan key:generate
```

Laravel 12 is inside the requested "Laravel 11+" range and is the line that still receives security fixes alongside Filament 3.3. If Composer resolves Filament 4, pin `filament/filament` to `^3.3` again. Do not switch the admin panel to another package.

`.env` database block, with values supplied locally:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=rebbastudio
DB_USERNAME=
DB_PASSWORD=
```

Planned media variables, left empty and unused:

```
FILESYSTEM_DISK=local
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=
AWS_BUCKET=
AWS_ENDPOINT=
BUNNY_STREAM_LIBRARY_ID=
BUNNY_STREAM_API_KEY=
LIVEKIT_URL=
LIVEKIT_API_KEY=
LIVEKIT_API_SECRET=
```

`AWS_ENDPOINT` selects a Wasabi endpoint. `league/flysystem-aws-s3-v3` is installed. Bunny Stream and LiveKit are server-side services that sign access only when their environment variables are set. No Bunny or LiveKit SDK is installed, and neither integration is live without credentials.

## Current application

Migrations, models, policies, `/api/v1` routes, Filament resources, and PHPUnit coverage are in `backend/`. Setup commands for this machine are in `backend/README.md`. `canAccessPanel` allows only an active `admin` account.

The Vue app keeps using its preview storage until `VITE_API_BASE_URL` points at this API. Do not change `frontend/` as part of backend setup.

## SMTP and the queue worker

Verification mail is queued. `QUEUE_CONNECTION=database` must stay in place, and a worker must run or the message remains in the `jobs` table.

Copy `backend/.env.example` to `backend/.env`. The example uses SMTP placeholders with empty credentials:

```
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

The project owner enters the real SMTP host, username, and password in the local `.env` only, and replaces the placeholder from address with the address of that SMTP account. Port 587 uses STARTTLS. Port 465 needs `MAIL_SCHEME=smtps`. Empty credentials cannot deliver mail. Failed SMTP attempts land in `failed_jobs`, and the account stays unverified.

Start the API, then start the worker in a second terminal from `backend/`:

```powershell
$php = "$env:LOCALAPPDATA\Programs\php-8.3.37\php.exe"
& $php artisan serve
& $php artisan queue:work
```

After credentials are saved, register with an inbox you control. Confirm the verification message arrives, then open the signed link. The link expires after 60 minutes. Queuing the job does not mark the email as delivered and does not verify the account.
