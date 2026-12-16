# RebbaStudio backend

Laravel API and Filament administration panel for the marketplace. This directory does not contain a Laravel application yet.

PHP 8.3.37 for Windows was downloaded to `%LOCALAPPDATA%\Programs\php-8.3.37`. Starting `php.exe` failed because an Application Control policy blocked the file. Composer was not installed. `artisan`, `vendor/`, and `composer.json` were not created, so this folder is not a runnable Laravel project.

## Required runtime

- PHP 8.3 with `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `tokenizer`, `xml`, `ctype`, and `bcmath`
- Composer 2
- MySQL 8 (MySQL Server 8.0.43 is already installed and the `MySQL80` service is running)
- Redis 7 (not installed on this machine)
- Laravel 11 or 12, kept compatible with Filament 3.x
- Laravel Sanctum
- Filament 3.x

Do not add Bunny Stream, LiveKit, payment, or S3 client packages until those integrations are approved. Configuration names for them belong in `.env.example` only.

## Install, once PHP can run

Run these commands from the repository root. They create this directory's Laravel application in place. Do not point them at `frontend/`.

```powershell
cd backend
composer create-project laravel/laravel:^12.0 .
composer require laravel/sanctum:^4.0
php artisan install:api
composer require filament/filament:"^3.3" -W
php artisan filament:install --panels --no-interaction
copy .env.example .env
php artisan key:generate
```

Create an empty MySQL database named `rebbastudio` with a local user. Put the host, port, database, username, and password in `.env` only. Never commit `.env`.

Then create the migrations described in `docs/database/database-design.md` and run:

```powershell
php artisan migrate
```

Full setup notes, including Redis and the admin panel guard, are in `docs/development/development-setup.md`.

## Intended layout

Business code will live under `app/` using Laravel's normal folders: `Enums`, `Http/Controllers/Api/V1`, `Http/Requests/Api/V1`, `Http/Resources/Api/V1`, `Models`, `Policies`, `Services`, and `Filament`. Routes for the marketplace are `/api/v1/*`. The Filament panel is a separate authenticated surface for `account_type = admin`.

Do not add empty classes ahead of a module. Add a controller, form request, resource, policy, and service when that module is approved for implementation.
