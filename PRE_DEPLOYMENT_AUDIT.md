# RebbaStudio Pre-Deployment Audit

Audit date: 21 December 2026  
Scope: existing Laravel API, Vue frontend, Filament admin, local SQLite data, and local media storage.  
Method: read-only review of application code, live browser checks, live API checks, and the existing automated commands. Application source was left unchanged during the audit. Existing records were kept. New audit accounts and one audit project were added so live journeys could be exercised.  
Environment measured: Windows local development. API at `http://127.0.0.1:8000` via `php artisan serve`. Frontend at `http://localhost:5173` via the Vite dev server. These timings are local measurements. They are the baseline for this audit, and Render production timings were measured separately as not available.

## 1. Overall application status

**Verdict: NOT READY FOR DEPLOYMENT**

The automated backend suite passed, the frontend typecheck passed, and the production frontend build passed. Core marketplace API journeys for registration, verification, login, settings, profile image upload, project creation, proposal acceptance, messaging authorization, and private attachment access worked in live local tests.

Deployment is blocked by production configuration, missing live admin access, untested inbox mail, local object-storage gaps, a live YouTube submission failure, and public legal/preview copy that still describes a frontend demonstration.

| Area | Result |
| --- | --- |
| `php artisan test` | Passed. 29 tests, 268 assertions, 59.45s |
| `php artisan route:list --path=api/v1` | 80 API routes listed |
| `php artisan about` | Local, debug enabled, SQLite, log mail, sync queue, config/routes uncached |
| `npx vue-tsc --noEmit` | Exit 0 |
| `npm run build` | Exit 0. Main JS `index-CNF0XxZR.js` 201.02 kB, gzip 76.22 kB |
| Laravel log | Recent local errors include a missing `login` route on non-JSON unauthenticated API calls, and a YouTube SSL failure |
| Live admin media review | Blocked. Local database has 0 administrator accounts |

## 2. Features tested and their results

Results below are from this audit unless marked as automated-only. A feature is marked passed only when it was exercised.

### Public pages and routes

The 15 public pages loaded in the browser:

| Page | Route | Result |
| --- | --- | --- |
| Home | `/` | Loaded catalog data from the API |
| Explore Talent | `/talent` | Loaded. Refresh kept the listing. Mobile layout showed the menu, filters, and 11–12 artists |
| Talent profile | `/talent/asha-reed` | Loaded. Images used `/fallback-frame.svg`. Contact dialog opened |
| Explore Studios | `/studios` | Loaded. One studio was listed before later audit studios were added |
| Studio profile | `/studios/audit-studio` | Loaded with fallback images and empty profile sections |
| Explore Projects | `/projects` | Loaded two existing listings |
| Project detail | `/projects/lumen-glass-passage` | Loaded. Cover image used the fallback frame |
| Services | `/services` | Loaded 12 disciplines from `/api/v1/services` |
| About | `/about` | Loaded. Copy still says the Laravel API is not connected |
| Contact | `/contact` | Form rendered. Successful submit was checked in the page source and left unsubmitted in the browser |
| FAQ | `/faq` | Loaded. Copy still describes a frontend preview |
| Privacy | `/privacy` | Loaded sample policy copy |
| Terms | `/terms` | Loaded sample terms copy |
| Login | `/login` | Loaded. Invalid credentials showed the API error |
| Register | `/register` | Loaded. Empty submit showed account-type and capability errors |

Additional routes:

| Route | Result |
| --- | --- |
| Unknown path | 404 page rendered |
| `/settings`, `/media`, `/post-project` while signed out | Redirected to `/login` with the original path in `redirect` |
| `/forgot-password` | Form rendered |
| `/verify-email?status=verified` | Verified status message rendered |
| `/admin/login` | HTTP 200 in 0.698s |

Navigation links in the header and footer were present on the audited pages. Page refresh on `/talent` and `/settings` restored the page. After login, refresh on `/settings` kept the signed-in account.

### Login and registration validation

- Login with an invalid email was blocked by the browser email field.
- Login with unknown credentials returned the message `These credentials do not match our records.` Browser login request time was 968 ms.
- Register with no account type showed `Choose an account type.` and `Select at least one capability.`
- Duplicate registration returned HTTP 422.
- Failed login API returned HTTP 422.

### Account settings and profile

- Live `PUT /api/v1/users/me` returned 200 and saved title `Senior Compositor`.
- Browser settings page showed the saved name, email, title, location, and verified status.
- Live password change returned 200 in 1.402s. The old password then failed, and the new password logged in.
- A freelancer requesting another user's `/api/v1/users/{id}` received 403.
- Settings refresh after login restored the account.

### Media and showreel

- Live profile image upload returned 201. Public access returned 200 `image/png`.
- Settings displayed the uploaded profile image from `/api/v1/media/2/access`.
- Talent explore requested media access for uploaded images. 10 of 12 listing images still used the fallback frame.
- Live YouTube submission failed with HTTP 500. The browser form displayed the raw cURL SSL error.
- Showreel page loaded for a signed-in user and showed no submissions after the failed YouTube attempt.
- RebbaStudio video file upload was covered by PHPUnit and left untested as a live browser upload in this audit.
- Admin approve/publish was covered by PHPUnit. Live admin review could not be run because the local database has no administrator.

### Images, responsive layout, console, and API errors

- Homepage reported 0 broken images. Several catalog images used the local fallback.
- Mobile talent layout at 390px had no horizontal overflow. The menu opened and listed the main routes.
- Login and YouTube API errors were shown on the page. The YouTube error exposed an internal cURL/SSL message.
- Frontend API calls use `Accept: application/json`. With that header, an unauthenticated private download returned 401 JSON.

### Functional journey matrix

| Journey | Live result | Automated result |
| --- | --- | --- |
| Freelancer registration and login | Passed. Register created the account. Login after verification returned 200 in 0.984s | Passed in PHPUnit |
| Team registration and login | Passed. Login returned 200 in 1.072s | Passed in PHPUnit |
| Studio registration and login | Passed. Login returned 200 in 1.060s | Passed in PHPUnit |
| Email verification | Passed for three audit accounts. Tampered signature returned 403. Resend returned 200 | Passed in PHPUnit |
| Password change | Passed | Passed in PHPUnit |
| Account settings update | Passed | Passed in PHPUnit |
| Profile image upload | Passed through the API and settings page | Passed in PHPUnit |
| Media upload of a video file | Live browser upload left untested | Passed in PHPUnit |
| YouTube showreel submission | Failed live with SSL certificate verification error | Passed in PHPUnit with HTTP fakes |
| Media review and approval by admin | Live review left untested. Non-admin admin routes returned 403 | Passed in PHPUnit |
| Public profile viewing | Passed for talent and studio profiles | Catalog routes returned 200 |
| Talent and studio exploration | Passed in the browser | Catalog routes returned 200 |
| Project creation | Passed for the verified studio. Freelancer create returned 403. Unverified create returned 403 | Passed in PHPUnit |
| Proposal submission | Passed with a string rate. HTTP 201 in 0.584s | Passed in PHPUnit |
| Proposal acceptance and assignment | Passed. Accept returned 200 and created an assignment | Passed in PHPUnit |
| Messaging | API passed. Participant read returned 200. Other user read returned 403. Vue messaging screen is absent | API covered by earlier backend tests |
| Private project media access | Owner download 200. Assigned freelancer download 200. Other user 403. Guest with JSON Accept 401 | Passed in PHPUnit |
| Logout and token handling | API logout returned 200. Reused token returned 401. Browser logout cleared the token and returned to login | Passed in PHPUnit |

Authorization checks that passed live:

- Unauthenticated `/api/v1/users/me` returned 401.
- Unauthenticated `/api/v1/admin/media` returned 401.
- Non-admin `/api/v1/admin/media` returned 403.
- A team account could not list another project's proposals.
- A team account could not read another conversation.
- A team account could not download another project's private attachment.

## 3. Failed tests and bugs

Automated tests: none failed. `php artisan test` reported 29 passed.

Live failures and defects:

1. **YouTube submission fails on this machine.** `POST /api/v1/media` returned 500 in 1.496s. The error was `cURL error 60: SSL certificate OpenSSL verify result: unable to get local issuer certificate` for the YouTube oEmbed request. The showreel form displayed that raw error.
2. **Unauthenticated API calls without `Accept: application/json` return 500.** Guest download and `/api/v1/users/me` without that header returned 500. The log recorded `Route [login] not defined.` The Vue client sends the Accept header, so the browser API path returned 401.
3. **Public pages still describe a preview.** About, FAQ, Contact, Privacy, Terms, talent profile credits/reviews, hire dialog, and the footer still say the product is a preview or that the API is disconnected.
4. **Messaging is API-only.** Conversation create and message post worked. The hire dialog stores a preview note and does not call the conversations API.
5. **Local admin operations cannot be performed.** Filament login page loads, and the users table contains 0 administrators.
6. **Catalog profiles are incomplete.** Talent cards and profiles show 0 years, fallback images, and empty about/skills/software sections for the sampled profile. Studio profile showed `0 people on the floor` and an empty founded value.
7. **Explore studios location filter included an empty radio option** in the loaded page snapshot.

Contact form submission, live video-file upload, live admin approval, and inbox delivery of verification mail were left unconfirmed by a completed live pass.

## 4. Login performance measurements

All values in this section are measured locally unless marked as an estimate.

### Stage trace

| Stage | What happens | Measurement |
| --- | --- | --- |
| 1. Frontend form submission | `LoginView` validates, then `auth.login()` posts credentials | Browser validation is immediate. Empty/invalid fields stay on the page |
| 2. API request | `POST /api/v1/auth/login` | Successful browser login: 1189 ms. Curl logins: 814–1072 ms. Failed browser login: 968 ms |
| 3. Laravel middleware | `auth` throttle, Sanctum, API cache headers | Included in the API totals. Isolated middleware time was left unseparated |
| 4. Database user lookup | `User::where('email')` | 0 ms in the CLI timing script. SQLite ping: 2 ms |
| 5. Password verification | `Hash::check`, bcrypt rounds 12 | 257 ms |
| 6. Token creation | `createToken('api')` | Included in the API total. Each successful login creates a new personal access token |
| 7. Account data retrieval | Login loads `providerProfile` and `organizations` | Relation load: 9 ms |
| 8. Frontend navigation | Router pushes `/`, then route guard calls `GET /api/v1/auth/user` | Browser `/auth/user` after login: 711 ms. Later settings navigation `/auth/user`: 994 ms |

### Login timings

| Call | Result | Time |
| --- | --- | --- |
| Failed login, curl | 422 | 638 ms |
| Freelancer login, curl | 200 | 984 ms |
| Team login, curl | 200 | 1072 ms |
| Studio login, curl | 200 | 1060 ms |
| Relogin after password change, curl | 200 | 814 ms |
| Successful login, browser | 200, then redirect home | 1189 ms |
| `GET /api/v1/auth/user` after browser login | 200 | 711 ms |
| `GET /api/v1/users/me`, three warm calls | 200 | 524 ms, 591 ms, 576 ms earlier warm set; settings page 877 ms |

### Why login feels slow

The measured login cost is mostly bcrypt cost 12 plus local PHP request overhead. User lookup and relation loading are small. After the login response, the frontend makes a second account request during navigation. Homepage catalog requests then run against `php artisan serve`, which handled overlapping browser requests slowly: after login, projects 1923 ms, providers 2502 ms, studios 3033 ms.

Bcrypt rounds 12 are a normal production setting. PHPUnit uses rounds 4, so test speed is a separate measurement from live login speed.

Auth routes are limited to 10 requests per minute per IP. During this audit that limit returned HTTP 429 for extra login and `/auth/user` calls.

## 5. Registration performance measurements

| Stage | Measurement or observation |
| --- | --- |
| Frontend validation | Browser showed required account type and capability errors before any API call |
| Backend validation | Duplicate email returned 422 |
| Password hashing | CLI `Hash::make`: 246 ms at bcrypt rounds 12 |
| User, organization, and profile creation | Inside one database transaction |
| Email verification generation and send | `sendEmailVerificationNotification()` runs inside that transaction. `VerifyEmailNotification` is synchronous. Local mailer is `log`, queue is `sync` |
| API response | Curl registration: 1632 ms, HTTP 201, `email_verified=false`. Earlier PowerShell registrations completed in about 1254–1317 ms |
| Frontend redirect | Registration stores the token and user from the register response. A separate live browser registration timing was left unmeasured in this pass |

Email processing blocks the registration response on this local setup because mail is sent during the request. With `MAIL_MAILER=log`, that send wrote to `laravel.log` and registration still returned in about 1.3–1.6s. SMTP delivery time on Render was left unmeasured. If production mail stays synchronous, SMTP latency will add directly to registration time. The open transaction also stays open until the mail send finishes.

## 6. Other performance bottlenecks

Measured:

| Item | Measurement |
| --- | --- |
| `/up` | Curl 629 ms |
| `/api/v1/providers?per_page=50` | Curl 540 ms. CLI query work 8 ms, 3 queries, 8 rows |
| `/api/v1/studios`, `/projects`, `/services`, `/categories` | Curl about 541–596 ms |
| Homepage navigation load event | 401 ms on one load, 963 ms on an earlier load |
| Homepage API requests | 3 calls: projects, providers, studios. Browser resource times ranged from 974 ms to 3033 ms depending on overlap |
| Explore Talent API | providers 674 ms, plus media access 478 ms and 1063 ms |
| Services page API | 672 ms |
| Profile image upload | 732 ms |
| Public image access | 733 ms |
| Project create | 587 ms |
| Message post | 1955 ms. `NotifyConversationParticipants` and `ConversationMessageReceived` implement `ShouldQueue`, and local `QUEUE_CONNECTION=sync` runs them during the request |
| Password change | 1402 ms |
| Frontend production bundle | Main JS 201.02 kB / gzip 76.22 kB. CSS 23.83 kB / gzip 5.89 kB. `dist` total 371,036 bytes across 42 files |
| Local public assets | `fallback-frame.svg` 801 bytes, `favicon.svg` 376 bytes |

Estimates and caveats:

- The 0.5s floor on many local API calls is consistent with `php artisan serve` overhead. That floor is a local estimate drawn from repeated `/up` and catalog timings around 0.53–0.63s.
- Homepage API times above 1s are consistent with serialized handling by the local PHP server. Isolated curl catalog calls were about 0.54–0.59s.
- Unsplash images remain on the login page and in `frontend/src/utils/media.ts`. One Unsplash request was observed on the homepage and login page. Those remote images are an external dependency.

Provider listing eager-loads `providerProfile.category` and `mediaAssets`, and the measured query count stayed at 3 for 8 providers. Login and `/auth/user` do not eager-load `mediaAssets`, so avatar and cover lookup can query media separately. That extra query cost was small next to bcrypt and server overhead.

## 7. Security findings

**CRITICAL**

- Local runtime has `APP_DEBUG=true`. A non-JSON unauthenticated API call returned an HTML 500 page. Production must run with debug disabled.
- `.env.example` still sets `APP_DEBUG=true`. A Render deploy that copies that example would expose debug output.
- Live mail is `log`. Verification and password-reset messages are written to the application log, including signed links. Those links must stay out of shared logs in production.
- No administrator exists in the local database, so media review and Filament administration cannot be operated on this dataset.

**HIGH**

- YouTube verification depends on an outbound HTTPS call. On this PHP install the call failed certificate verification, and the API returned the internal cURL error to the browser.
- `FRONTEND_URL` is `http://127.0.0.1:5173`. Vite answered on `http://localhost:5173` and refused `http://127.0.0.1:5173`. Browser verification redirects use `FRONTEND_URL`.
- Sanctum bearer tokens are stored in `localStorage` or `sessionStorage`. Logout deletes the current token. A password change did leave a different account token valid, and the changed account's earlier tokens were left unchecked after logout of the latest token.
- Auth throttle is 10 requests per minute. That protects login, and it also returned 429 during ordinary repeated audit calls.

**MEDIUM**

- API authentication expects JSON. Requests missing `Accept: application/json` redirect toward a missing `login` route and fail with 500.
- Public profile images are readable without a signature when visibility is public. Private project attachments correctly required authorization when the client sent JSON.
- CORS allowed `http://localhost:5173` with credentials during the preflight check.
- Filament resources exist for users, organizations, projects, proposals, assignments, reviews, services, categories, and media. Live administrator login was left untested because no admin account is present.

**LOW**

- Session cookie `http_only` defaults to true. `secure` depends on environment and is unset in the checked config path.
- Each login issues a new token. Local token count was 11 before the later audit logins.

Passed security checks:

- Suspended-login and verification rules are covered by PHPUnit.
- Other-user profile, proposal list, conversation, and attachment access returned 403.
- Tampered verification links returned 403.
- Non-admin media approval returned 403.
- Unverified project creation returned 403.

## 8. Database and storage findings

- Live local database is SQLite. `.env.example` targets MySQL. This audit did not switch databases, run `migrate:fresh`, or delete records.
- Local catalog at the start of the browser pass: 8 providers, 1 studio, 2 projects, 1 media asset, 12 categories, 3 unverified users. Later audit registrations increased those counts.
- `php artisan about` reported `public/storage` as not linked. Image bytes are served through `/api/v1/media/{id}/access`, and the uploaded profile image was readable through that route.
- `MEDIA_DISK` resolved to `local`. `.env.example` leaves Wasabi keys empty. Live Wasabi upload was left untested.
- Registration writes user, organization, membership, studio profile, provider profile, and the verification notification in one transaction.
- Proposal acceptance creates one assignment. PHPUnit covers rollback when assignment creation fails. Live acceptance created an assignment.
- Message notification is queued in code and executed inline while the queue driver is `sync`.
- Laravel log contained historical testing conflict messages and one local 30-second timeout from 20 December 2026. Current audit requests completed without that timeout.

## 9. Deployment blockers

These items block a Render deployment:

1. Production environment is unset for this app: debug is enabled locally, database is SQLite, mail is log, queue is sync, media disk is local, Wasabi credentials are empty, and no `render.yaml` is present.
2. Inbox email delivery is unconfigured. Verification, resend, and password reset currently write to the log.
3. No administrator account is available for Filament or `/api/v1/admin/media`.
4. Live YouTube submission failed certificate verification on the audited PHP install, and the UI showed the internal error.
5. Privacy Policy and Terms are sample demonstration copy and state that they must be replaced before launch.
6. `FRONTEND_URL` and the Vite host do not match on this machine, so email verification redirects can land on a closed host.
7. Public storage link is missing. Confirm the production media disk and public URL strategy before serving uploaded files.
8. Config, routes, and Filament caches are cold. Production should cache them after environment values are set.

## 10. Recommended fixes ordered by priority

### CRITICAL — Must fix before deployment

1. Set production environment values for Render: `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_KEY`, MySQL, HTTPS `APP_URL` and `FRONTEND_URL`, and matching CORS/Sanctum domains. Proposed fix: add a Render service definition and production env vars, then run migrations against the production database without `migrate:fresh`.
2. Configure real mail delivery and confirm a verification message arrives in an inbox. Proposed fix: set SMTP or a transactional mail provider, keep verification sending reliable, and stop writing signed links to a shared log.
3. Create the production administrator through the documented `ADMIN_EMAIL` / `ADMIN_PASSWORD` seed path, then sign in to Filament and approve one media item. Proposed fix: seed the admin in the production database and retest review, publish, and reject.
4. Replace sample Privacy and Terms pages with launch copy. Proposed fix: publish reviewed legal text and remove the demonstration notices from About, FAQ, Contact, footer, and profile sample credits.
5. Make YouTube verification succeed on the deployment PHP image, with a valid CA bundle, and return a safe validation message when YouTube cannot be reached. Proposed fix: fix outbound TLS, catch transport failures, and keep the raw cURL text out of the API response.
6. Point `FRONTEND_URL` at the public frontend origin that actually serves the Vue app.

### HIGH — Should fix before deployment

1. Move registration and message mail off the request path, or confirm SMTP time stays acceptable. Proposed fix: queue verification and conversation notifications with a running queue worker, and send the verification notification after the registration transaction commits.
2. Configure durable media storage for Render. Proposed fix: set the production media disk, credentials, and retention, then retest image upload, public access, and private attachment download.
3. Return JSON 401 for every unauthenticated `/api/*` request, including clients that omit the Accept header. Proposed fix: force API requests to render JSON authentication failures and add a named login route only if browser redirects are required.
4. Connect the hire/contact dialog to the conversations API, or remove the preview confirmation until that screen exists. Proposed fix: post through `/api/v1/conversations` and add a signed-in inbox, or hide the preview dialog.
5. Cache config, routes, and views in the Render build, and run the API behind a production PHP server rather than `php artisan serve`.
6. Revoke other tokens on password change and password reset. Proposed fix: delete the user's other personal access tokens after a successful password update.

### MEDIUM — Improve before or shortly after deployment

1. Replace remaining preview copy and sample profile credits/reviews with live empty states.
2. Fill or hide empty profile fields such as 0 years, blank rate, and `0 people on the floor`.
3. Serve local fallback art for missing catalog images, and review the remaining Unsplash URLs.
4. Eager-load `mediaAssets` on login and `/auth/user` if avatar URLs are required immediately after sign-in.
5. Re-measure login, registration, homepage, and explore pages on the Render environment after the production server is in place.
6. Link `public/storage` if any production path still expects public disk URLs.
7. Raise or separate auth rate limits only after confirming login abuse protection remains in place.

### LOW — Optional improvement

1. Correct small listing labels such as `1 studios`.
2. Remove the empty studio location filter option.
3. Add a frontend messaging view after the API inbox is product-ready.
4. Keep the current frontend bundle split; the measured main bundle is already moderate.

## Verdict

**NOT READY FOR DEPLOYMENT**

Supporting results:

- Automated checks passed: 29 PHPUnit tests, Vue typecheck, and production build.
- Live freelancer, team, and studio login passed after signed email verification.
- Live settings, password change, profile image upload, project creation, proposal acceptance, messaging authorization, private attachment authorization, and logout passed.
- Live YouTube submission failed.
- Live admin review was blocked by the absence of an administrator account.
- Mail, database, storage, debug mode, legal copy, and frontend URL configuration are still local or demonstration settings.

Phase 6 and Render deployment were left unstarted.
