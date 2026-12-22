# RebbaStudio Phase 6 Report

Date: 21 December 2026  
Scope: audit fixes and local performance work on the existing Vue 3 and Laravel 12 application.  
Render deployment was not started. Existing SQLite records were kept. No `migrate:fresh` or other destructive database command was run. Bcrypt rounds stayed at 12 locally.

## 1. Audit findings addressed

| Audit finding | What changed | Result |
| --- | --- | --- |
| Login felt slow, and the browser called `GET /api/v1/auth/user` immediately after login | Login and registration now reuse the authenticated user payload for the next navigation. Page refresh still hydrates from `/api/v1/auth/user`. Login, register, and `/auth/user` eager-load `mediaAssets`. Bcrypt was left unchanged. | Browser login after the fix issued `POST /api/v1/auth/login` and did not issue `/api/v1/auth/user` on the following home navigation. |
| Registration waited on synchronous verification mail inside the database transaction | Account creation commits first. `VerifyEmailNotification` is queued and runs after commit. A mail or queue failure is reported and does not roll back the account. Resend remains available. Signed links still expire after 60 minutes. | Live registration returned HTTP 201 in 598 ms. The Laravel log did not grow during that response. The queue worker later wrote the verification message. |
| YouTube submission failed with cURL error 60 and showed the raw transport error | PHP on this machine has `curl.cainfo` and `openssl.cafile` unset. The app now uses `backend/resources/certs/cacert.pem` when those settings are empty. SSL verification stays on. Transport failures return a validation message. | Live YouTube submission returned HTTP 201 in 862 ms. An inaccessible video returned HTTP 422 with `This YouTube video is not accessible or cannot be embedded.` The response did not contain `cURL`. |
| Unauthenticated API calls without `Accept: application/json` returned 500 | API requests now render JSON authentication failures. | `GET /api/v1/users/me` without that header returned HTTP 401 and `{"message":"Unauthenticated."}`. |
| Password change left other tokens valid | A successful password change deletes the user's other personal access tokens and keeps the current token. Password reset still deletes every token. | Live check: the other token returned 401, and the current token returned 200. |
| Public pages still described a frontend preview | About, FAQ, Contact, Privacy, Terms, footer, profile empty states, hire dialog, and homepage testimonials were rewritten to match the current application. Legal pages state that they are not counsel-reviewed. | Browser checks confirmed the updated copy. The hire dialog states that this screen does not send a message. |
| Production configuration was undocumented for deployment | `backend/README.md` and `backend/.env.example` now list the required production settings without real credentials. | Documentation only. No production secrets were added. |

Both YouTube submission options remain on `/media`: an existing YouTube link, and an upload for RebbaStudio review.

## 2. Files changed

Backend:

- `backend/app/Http/Controllers/Api/V1/AuthController.php`
- `backend/app/Http/Controllers/Api/V1/UserController.php`
- `backend/app/Notifications/VerifyEmailNotification.php`
- `backend/app/Services/RegistrationService.php`
- `backend/app/Services/YoutubeLinkService.php`
- `backend/bootstrap/app.php`
- `backend/resources/certs/cacert.pem`
- `backend/tests/Feature/AccountAndMediaDisplayTest.php`
- `backend/tests/Feature/MarketplaceTest.php`
- `backend/tests/Feature/MediaWorkflowTest.php`
- `backend/tests/Feature/VerificationTest.php`
- `backend/.env.example`
- `backend/README.md`
- `README.md`

Frontend:

- `frontend/src/stores/auth.ts`
- `frontend/src/views/auth/RegisterView.vue`
- `frontend/src/views/auth/VerifyEmailView.vue`
- `frontend/src/views/public/AboutView.vue`
- `frontend/src/views/public/ContactView.vue`
- `frontend/src/views/public/FaqView.vue`
- `frontend/src/views/public/PrivacyView.vue`
- `frontend/src/views/public/TermsView.vue`
- `frontend/src/views/public/ProjectDetailView.vue`
- `frontend/src/views/public/TalentProfileView.vue`
- `frontend/src/views/public/TalentExploreView.vue`
- `frontend/src/views/public/StudiosExploreView.vue`
- `frontend/src/views/public/StudioProfileView.vue`
- `frontend/src/components/forms/HireDialog.vue`
- `frontend/src/components/layout/AppFooter.vue`
- `frontend/src/components/sections/TestimonialsSection.vue`
- `frontend/src/data/content.ts`

Local runtime only, not a source change for commit of secrets:

- `backend/.env` now uses `QUEUE_CONNECTION=database` and `FRONTEND_URL=http://localhost:5173`. `MAIL_MAILER` remains `log`. `APP_DEBUG` remains `true`. `BCRYPT_ROUNDS` remains `12`. `DB_CONNECTION` remains `sqlite`.

`PRE_DEPLOYMENT_AUDIT.md` was already present as an untracked audit file and was not rewritten.

## 3. Performance measurements before and after

These are local Windows measurements against `php artisan serve` at `http://127.0.0.1:8000` and Vite at `http://localhost:5173`. They are not Render timings. `php artisan serve` handles one request at a time, so overlapping browser calls stay slow.

| Measurement | Before, from the pre-deployment audit | After Phase 6 |
| --- | --- | --- |
| Curl registration | 1632 ms, HTTP 201. Earlier registrations about 1254–1317 ms | 598 ms, 545 ms, and 531 ms, HTTP 201 |
| Curl login | 814–1072 ms | 498–582 ms on the successful Phase 6 logins. One later login took 3947 ms while the local server was busy |
| Browser login | 1189 ms, then `GET /api/v1/auth/user` 711 ms | Browser `POST /api/v1/auth/login` 1720 ms. No `/api/v1/auth/user` request on the following home navigation |
| `GET /api/v1/auth/user` | 711 ms after browser login | 254 ms on a direct curl call after login. The browser still calls this route on a full page refresh |
| `GET /api/v1/users/me` | 524–591 ms | 248 ms |
| Settings update | Not separately timed in the audit summary | 276 ms |
| Profile image upload | 732 ms | 323 ms |
| YouTube submission | HTTP 500 in 1496 ms, raw cURL SSL error | HTTP 201 in 862 ms |
| Message post | 1955 ms while the queue driver was `sync` | 291 ms with `QUEUE_CONNECTION=database` and a running worker |
| Password change | 1402 ms | 729 ms |
| Guest `/api/v1/users/me` without `Accept: application/json` | HTTP 500 | HTTP 401 in 295 ms |
| Homepage catalog calls after login | Projects 1923 ms, providers 2502 ms, studios 3033 ms | Projects 1978 ms, providers 2619 ms, studios 3347 ms, plus one media access call at 3389 ms |
| Main JS bundle | 201.02 kB, gzip 76.22 kB | 201.11 kB, gzip 76.21 kB |
| CSS bundle | 23.83 kB, gzip 5.89 kB | 23.83 kB, gzip 5.89 kB |

Login is still dominated by bcrypt rounds 12 and local PHP request overhead. The useful change is that the browser no longer waits for a second account request before finishing the post-login navigation. Registration is faster locally because the HTTP response no longer waits for mail delivery. Homepage catalog timings did not improve, and they remain limited by the single-threaded local server.

## 4. Tests and results

Automated commands:

| Command | Result |
| --- | --- |
| `php artisan test` | Passed. 30 tests, 278 assertions, 2.63 s. PHPUnit uses bcrypt rounds 4, SQLite `:memory:`, `QUEUE_CONNECTION=sync`, and `MAIL_MAILER=array`. |
| `npx vue-tsc --noEmit` | Exit 0 |
| `npm run build` | Exit 0 |

New automated coverage:

- Login returns the account email.
- An unauthenticated API call without a JSON Accept header returns 401.
- `VerifyEmailNotification` implements the queue contract.
- A YouTube transport failure returns 422 and does not include `cURL`.
- Password change keeps the current token and rejects the other token.

Live local checks:

| Journey | Result |
| --- | --- |
| Registration | HTTP 201. Response included the new email and `email_verified=false`. |
| Verification email | Queued, then written to `storage/logs/laravel.log` by `php artisan queue:work`. The signed link verified the account. |
| Resend | HTTP 200, `Verification email queued. If it does not arrive, resend it from this page.` |
| Login | HTTP 200. Response included the email. Browser login stored the user and opened the home page. |
| Settings | Browser settings page showed the saved name, email, title `Senior Compositor`, location `Pune`, and verified status. |
| Profile image upload | HTTP 201. |
| YouTube link submission | HTTP 201, `pending_review`. The showreel page listed `Phase 6 link`. |
| RebbaStudio upload option | The `/media` page still shows both options. A new live video file was not uploaded in this pass. PHPUnit still covers upload, review, publication, and removal with fakes. |
| Project, proposal, assignment | Studio project created. Provider proposal created. Acceptance created assignment 4. The project page showed the accepted proposal and an active assignment. |
| Messaging | Conversation opened and a message was stored. A verified stranger received 403 when posting to that conversation. |
| Private attachment | Owner download returned 200. A verified stranger received 403. |
| Authorization | Unverified YouTube submission returned 403. A freelancer requesting another user returned 403. |
| Logout | HTTP 200. The reused token returned 401. |
| Public copy | About, Privacy, Terms, FAQ, Contact, footer, homepage testimonials, talent profile, hire dialog, and project attachment modal were checked in the browser. |

Mail was verified only through the Laravel log. No inbox delivery was tested.

## 5. Remaining blockers

The application is still not ready for Render deployment.

1. Production environment values are unset. Local `APP_DEBUG` is still `true`, so some error responses still include exception class and file paths.
2. Mail is still `MAIL_MAILER=log`. Verification, resend, and notification messages were not delivered to an inbox.
3. The local database is still SQLite. MySQL credentials were not configured or tested.
4. No administrator account is present, so Filament review and publication were not retested.
5. Wasabi, S3, Bunny Stream, and LiveKit credentials are empty. Those integrations were not tested with real credentials.
6. `public/storage` is still unlinked. Local images continue to be served through the API access route.
7. Privacy and Terms are operational descriptions. They are not counsel-reviewed legal documents.
8. The hire dialog still does not send a conversation message. Messaging remains an API feature without a signed-in inbox screen.
9. A queue worker must stay running wherever `QUEUE_CONNECTION=database`.
10. Production should run behind a real PHP server. Local homepage requests are still serialized by `php artisan serve`.
11. Contact address and mailbox on the contact page are still placeholders.
12. Unsplash images remain on the login page and in `frontend/src/utils/media.ts`.

## 6. Production configuration still required

Set these on the deployment host. Do not commit real values.

| Setting | Required production value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generated on the server |
| `APP_URL` | Public HTTPS API origin |
| `FRONTEND_URL` | Public HTTPS origin of the Vue app |
| Database | MySQL with a dedicated user. Do not run `migrate:fresh` |
| Mail | A real mail transport and from-address. `log` does not deliver to an inbox |
| Queue | `QUEUE_CONNECTION=database` or `redis`, plus a running `php artisan queue:work` process |
| Media | Local disk, or Wasabi/S3 keys, region, bucket, and endpoint |
| Bunny Stream | API key, library id, token key, and CDN hostname |
| LiveKit | URL, API key, and API secret |
| CORS and Sanctum | Origins that match the public Vue host |
| Admin | `ADMIN_EMAIL` and `ADMIN_PASSWORD`, then `php artisan db:seed` |
| PHP TLS | A CA bundle. This app can use `resources/certs/cacert.pem` when `curl.cainfo` and `openssl.cafile` are empty. SSL verification must stay enabled |
| Caches | Config, route, and view caches after the production values are set |

Render deployment was left unstarted.
