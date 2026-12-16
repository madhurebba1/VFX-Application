# Development setup

Checked on this machine on 16 December 2026.

| Requirement | Result |
|---|---|
| PHP 8.3 | Not executable. PHP 8.3.37 NTS x64 was downloaded to `%LOCALAPPDATA%\Programs\php-8.3.37`. `php.exe -v` failed: Application Control blocked the file. |
| Composer 2 | Not installed. |
| Laravel | Not created. |
| Filament 3 | Not installed. |
| Sanctum | Not installed. |
| MySQL 8 | Installed. `mysql.exe` reports `Ver 8.0.43`. Windows service `MySQL80` is running. A second service, `MySQL267`, is also running. No application database or user was created. |
| Redis 7 | No Redis service is installed. |
| Frontend | Present in `frontend/`. It was not modified. |

## What has to be true before `composer create-project`

1. A PHP 8.3 executable that this machine allows to start.
2. Extensions: `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, plus the built-ins `ctype`, `dom`, `filter`, `hash`, `pcre`, `session`, `tokenizer`, and `xml`.
3. Composer 2 on `PATH`.
4. A MySQL 8 database, created locally, for example `rebbastudio`.
5. Redis 7 listening on `127.0.0.1:6379` when queue, cache, or session drivers are switched to `redis`. Until Redis exists, local `.env` should keep `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, and `SESSION_DRIVER=database`.

Do not commit `.env`. Do not put database passwords, `APP_KEY`, S3 keys, Bunny keys, or LiveKit keys in documentation or in git.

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

`AWS_ENDPOINT` is how a Wasabi endpoint would be selected later. Do not install `league/flysystem-aws-s3-v3`, a Bunny SDK, or a LiveKit SDK in the foundation.

## After install

1. Add the enums, migrations, and models from `docs/database/database-design.md`.
2. Register policies in `AppServiceProvider`.
3. Add the `/api/v1` groups from `docs/api/api-structure.md` only as each module is approved.
4. Point Filament's `canAccessPanel` at `account_type === admin`.
5. Run `php artisan migrate` and `php artisan test`.

The Vue app keeps using its preview storage until `VITE_API_BASE_URL` points at this API. Do not change `frontend/` as part of backend setup.
