# Session Handoff: Replacing the Love INC Check-In App

Notes from the planning session on 2026-12-19, for picking the work back up (for example from WSL).

## Goal

Replace the Windows desktop app **Love INC Volunteer Check-In** (VB.NET WinForms, SQL Server) with a web app in this repo.

## Where the legacy app lives

- Windows: `C:\Users\jschutte\repos\LoveINC_CheckIn_V_5_0_2_02a`
- WSL: `/mnt/c/Users/jschutte/repos/LoveINC_CheckIn_V_5_0_2_02a`
- Source code is in the `LoveINC_CheckIn/` subfolder. Key files:
  - `FrmMain.vb`: the kiosk check-in wizard
  - `FrmAdmin.vb`: the admin screen
  - `Mod_Sql.vb`: check-in, check-out and data loading
  - `Mod_AutoCheckOut.vb`: the auto check-out
  - `Mod_Common.vb`: configuration, backup and admin check
  - `Mod_Email.vb`: email alerts
- Also in that folder: `Quick Overview Check INOut.pdf` (user guide), `ministry list.xls`, and logos and sounds under `LoveINC_CheckIn/Resources/`.
- The app is in production on a Windows server.

## What the legacy app does

### Kiosk wizard (FrmMain)

The steps are tabs, but users can only move between them with the Next and Back buttons.

1. **Announcement:** shows an RTF announcement file, the branding ("Volunteer Check-In / Love. Serve. Connect.") and a "Check In/Out" button.
2. **Select User:** "Scan Your Barcode or Type Your Name". The name search updates as the person types. A barcode scan, or a unique match followed by Enter, selects the person automatically.
3. If the person is **already checked in**, the app goes to the **Check Out** tab. It shows when they checked in and which ministry, with a Check Out button.
4. **Select Area:** a ministry dropdown that starts with the person's last-used and default ministries. Only valid ministries are accepted.
5. **Questions:** active Yes/No screening questions (originally COVID), in order. Next appears only after every question is answered.
6. **Internal Questions / Logging In:** a placeholder step that completes the check-in straight away.

### What check-in does

- Inserts a row into `CHKIN_CheckIN_Log`.
- Saves each answer to `ChkIN_SignIn_QuestionsLog`.
- Updates the person's last login and ministry.
- If all answers are acceptable, it plays a sound and says "Thank you for being here" out loud.
- If any answer differs from the expected answer, it plays a warning sound, reads a message out loud, checks the person straight back out, and shows "not checked in". The email alert for this case is commented out.
- After every check-in, it runs the auto check-out if that hasn't run in the last 4 hours.

### Admin screen (FrmAdmin)

- **Who Is Here:** a filterable list of everyone checked in, with Refresh and AutoCheck Out.
- **Edit-Add Users:** volunteer details: first and last name, home and cell phone, default and last ministry, comment, and an Active flag. Also add-new, and a filter to show only active users.

### Other features

- **Menu:** Admin Panel, edit announcement, Create Backup, Auto Check Out, Save Config, and Show Variables (a troubleshooting screen).
- **Who sees the admin menu:** a few hard-coded Windows usernames, plus users marked `IsAdmin=1` with a matching `ADUserName` in `CHKIN_Users_Names`.
- **Command-line options:**
  - `/AUTOCHECK`: checks out anyone who has been checked in for more than 620 minutes and logs the run to `AutoCheckOutLog`. Meant to run as a scheduled task.
  - `/SQLBACKUP`: runs the stored procedure `BackupAndVerify_LoveINC`.

### SQL Server tables (database `LoveINC`)

- `CHKIN_Users_Names`: ID, FirstLast, first and last name, phones, MinistryArea_Default, MinistryArea_LastLogIn, Active, IsAdmin, ADUserName, Comment
- `CHKIN_CheckIN_Log`: ID, EventDateTime_IN, EventDateTime_Out, UserID, MinistryArea, CheckedOut, Comment
- `CHKIN_Signin_Questions`: ID, Question, ResponseY, ResponseN (the expected answers), Active, OrderBy
- `ChkIN_SignIn_QuestionsLog`: UserID, QuestionID, ResponseN, ResponseY, EventID
- `AutoCheckOutLog`: ID, AutoCheckOutDateTime, PCName, UserName
- A ministry table, loaded by `LoadMinistry()` in `Mod_Sql.vb`. Check the exact name there.

### Security problems in the legacy app (do not carry these over)

- Database queries paste text values straight into the SQL, which allows SQL injection.
- `.pfx` signing certificate files are kept in the source folder.

## Reference project

https://github.com/NSWSESMembers/seslogin (MIT license). It's a volunteer kiosk check-in/out app with activity categories, reporting and member import. It is written in Rust, React/Relay and AWS Lambda/DynamoDB, and is tied to their AWS account. **Use it for feature and UX ideas only, not code.**

## Recommended stack (proposed, not yet confirmed by the user)

- **Laravel (PHP) + MariaDB.** The user suggested PHP and MariaDB.
- **Filament** for the admin side: volunteers, ministries, screening questions, Who Is Here, reports.
- **The kiosk page:** a plain page with a little JavaScript, run in full-screen browser kiosk mode.
- **Docker Compose** for a self-hosted setup.

### How legacy features map to the web version

| Legacy | Web version |
|---|---|
| Barcode scanner | Scanners act like a keyboard, so the browser sees the code plus Enter |
| Name search as you type | A small search request while the person types |
| Spoken text and sounds | Built into the browser (`speechSynthesis` and audio) |
| Screening questions | Configurable questions that admins can turn on or off |
| `/AUTOCHECK` | Laravel scheduler run by cron, checking people out after a set time |
| `/SQLBACKUP` | Nightly `mysqldump` |
| Announcement RTF | Rich-text announcement edited in the admin panel |
| Admin by Windows username | Real logins with roles: admin, staff, kiosk |
| Email alert settings | Mail settings in `.env`, never committed |

### Ideas to add

- Reports: hours per volunteer, per ministry and per date range, with CSV export
- Activity categories
- A kiosk-only login that can't reach the admin pages
- Printable QR or barcode badges

### Data migration

A one-time script that copies users, the check-in log, questions, question answers and ministries from SQL Server to MariaDB, keeping the history.

## Decisions (2026-12-19)

1. **Hosting:** runs in Docker, most likely against an external MariaDB. Local development and testing use a MariaDB container in Docker Compose. The app must take all DB settings from env vars, and the DB service in Compose must be optional (for example a `local-db` profile or an override file).
2. **Network:** externally facing. HTTPS is terminated by an ingress or tunnel, so the app runs plain HTTP behind it and must trust proxy headers (`TrustProxies`, `APP_URL` https).
   - **Admin side:** Google OAuth login (Laravel Socialite). No local passwords. Admins come from a configurable email allow-list (`ADMIN_EMAILS` env var, comma-separated), set in `.env`.
   - **Kiosk:** QR-code device pairing modelled on seslogin. See "Kiosk pairing design" below.
3. **Screening questions:** general, configurable questions that admins turn on and off and order. The area/ministry selection stays as its own step. The legacy app already had it ("Select Area"), and seslogin's category picker is the UX model: recent and popular picks first, then search.
4. **Stack confirmed:** Laravel + Filament + MariaDB.
5. **Wording (2026-12-20):** the UI says **Ministry/Ministries** everywhere: admin, kiosk, reports and CSV headers. The user expects Love INC to prefer that over "area".

## What seslogin does (researched 2026-12-19)

- **Kiosk pairing:** the kiosk browser creates a key pair and shows a QR code for its enrolment request, which lasts 30 minutes. A logged-in admin scans the QR code on a phone and approves it, which binds the kiosk. Every kiosk request is signed. The binding lasts 14 days and slides forward with use. Admins can revoke or reactivate it.
- **Sign-in:** type or scan an ID, then Enter. The same ID toggles between in and out.
- **Category pick:** "Popular here recently", "Your recent picks" and "More categories" (grouped, searchable with 2+ letters). A confirm screen follows.
- **Forgot to sign out:** after 12 hours the kiosk asks at the next scan. "I forgot" closes the visit at arrival + 1 hour. Optional reminder emails.
- **Also:** badges and streaks, unit leaderboards, offline alerts per kiosk.

## Kiosk pairing design (proposed)

A simpler version of seslogin's approach that fits Laravel:

1. An unpaired kiosk opens `/kiosk`. The server creates a pairing request (random ID plus a short code, expires in 10 minutes) and the kiosk shows a QR code for `https://<host>/admin/kiosks/pair/<id>`.
2. An admin scans the QR code on a phone, logs in with OAuth if needed, names the kiosk and approves it.
3. The kiosk polls the request. Once it is approved, the server sets a long-lived, httpOnly, Secure cookie holding a random device token. The DB stores only a hash of the token. The expiry slides forward with use (for example 30 days).
4. Kiosk routes accept only a valid device token. The token can't reach the admin panel. Admins can see kiosks (name, last seen) and revoke them.

## Deferred

- **Volunteer self-service on phones** (seslogin's emailed links and passkeys): later.

## Status (2026-12-19): starter project built, not yet committed

Done and tested (29 feature tests passing, `docker compose exec app php artisan test`):

- Laravel 13 + Filament 5 + Livewire 4 on FrankenPHP. `compose.yaml` runs app, scheduler, queue and an optional MariaDB (`local-db` profile). `docker/Dockerfile` has `dev` and `prod` targets. The prod image runs non-root on :8080 and has been smoke-tested behind a fake HTTPS proxy.
- Schema in `database/migrations/2026_12_19_000100_create_checkin_tables.php`: ministries, volunteers, screening_questions, visits, visit_answers, kiosks, kiosk_pairings, auto_checkout_runs, announcements. Tables that map to legacy ones carry a `legacy_id` for the data migration.
- Kiosk: `app/Livewire/KioskScreen.php` + `resources/views/livewire/kiosk-screen.blade.php`. Plain CSS and JS in `public/` (no Node build). Speech and tones use browser APIs.
- Pairing: `app/Http/Controllers/Kiosk/*`, `app/Services/KioskPairingService.php`, `app/Http/Middleware/EnsureKiosk.php`. The token is claimed only by the browser session holding the pairing secret. The admin must type the code shown on the kiosk, and the approval page shows the requester's IP and user agent.
- Admin: Google-only login (`app/Filament/Pages/Auth/GoogleLogin.php`, `app/Http/Controllers/Auth/GoogleAuthController.php`) with the `ADMIN_EMAILS` allow-list checked on every request. Filament resources for check-ins (Who is here / Today / All tabs, check-out, auto check-out), volunteers, areas, screening questions, announcements and kiosks (rename, revoke).
- Auto check-out: `php artisan checkin:auto-checkout`, scheduled every 15 min (`routes/console.php`).

Gotchas found:

- `compose.yaml` must not use `env_file: .env`. Real env vars override phpunit.xml (`force` doesn't reach `$_SERVER`), so the tests would run against MariaDB.
- Reading `.env*` files is denied for Claude in this environment. `.env.example` was rewritten from scratch.

## Status (2026-12-20): branding, settings, reports

- **Branding:** `app/Support/Branding.php`, admin page `app/Filament/Pages/BrandingSettings.php`. The logo is stored base64 in the `settings` table and served from `/branding/logo?v=<hash>`. Raster formats only (SVG rejected).
- **Check-in settings** moved from env to the database: `app/Support/CheckInSettings.php` plus page `CheckInSettingsPage`. Env values are fallbacks. `ADMIN_EMAILS` and the Google keys stay in env on purpose.
- **Reports**, modelled on seslogin's Activity > Totals, Breakdown and Daily (no heatmap or badges yet): `app/Services/ReportService.php`, `app/Support/ReportPeriod.php`, `app/Filament/Pages/Reports.php`, widgets in `app/Filament/Widgets/`. CSV exports guard against formula injection.
- `visits.duration_minutes` is kept in step by a model `saving` hook.
- **Behaviour change:** auto check-out now closes visits at check-in plus a configured credit (default 60 minutes, like seslogin), not at "now". Legacy data migrated later will still have the old long durations.
- **Fixed:** `config/app.php` ignored `APP_TIMEZONE`.
- The legacy source is now only a zip: `/mnt/c/Users/jschutte/repos/LoveINC_CheckIn_V_5_0_2_02a.zip`. Its `2020-09_Love INC Logo.png` can be uploaded as the logo.

## Status (2026-12-20): Home Assistant app, CI

- GitHub: https://github.com/jschutte27/volunteer-checkin (public). Commits use the GitHub noreply email (set in this repo's git config).
- CI (`.github/workflows/docker.yml`): tests, the HA app linter, then amd64-only images on ghcr.io (ARM dropped at the user's request, 2026-12-20): `volunteer-checkin` (prod) and `volunteer-checkin-ha` (HA app, tagged with the `homeassistant-app/config.yaml` version; built only for GitHub releases `v<version>`, and the tag must match).
- HA app: `repository.yaml`, `homeassistant-app/`, `docker/ha/`. Tested locally with a simulated `/data/options.json` (SQLite and external MariaDB). The `mariadb_addon` mode, which uses the Supervisor services API, can only be tested inside Home Assistant.
- How config reaches the app: dev = bind-mounted `.env` file; prod image = env vars; HA = options.json converted to env vars at start.

## Status (2026-12-21): volunteer self check-in

- Volunteers sign in with Google at `/me` (on their own phone) and check in/out. They're matched by the email on their active volunteer record (case-insensitive, Google-verified). One email can belong to several volunteers, who then pick who is checking in.
- Kept separate from admin auth: `app/Support/VolunteerSession.php` (session plus an encrypted 60-day remember cookie, re-checked against the DB on every request). `/` sends paired kiosks to `/kiosk` and everyone else to `/me`.
- The kiosk and the phone share the check-in steps: `app/Livewire/Concerns/CheckInFlow.php` and `resources/views/livewire/partials/check-in-steps.blade.php`.
- `visits.check_in_method`: kiosk | self | admin. `checkout_method` gains `self`.
- Toggle: Check-in settings → "Let volunteers check in on their own phone" (default on).
- The Google OAuth consent screen must be External and published for volunteers' personal accounts.

## Status (2026-12-22): kiosk sign-up with optional approval

- Kiosk "New here? Sign up" creates a volunteer (`signed_up_at` set). If the email matches an active volunteer, that record is reused; a deactivated volunteer's email is refused.
- `volunteers.approved_at` / `approved_by`. Staff-created volunteers are auto-approved (model `creating` hook), and the migration backfilled existing rows.
- `CheckInService::awaitingApproval()`: pending, approval required, and at least one previous visit -> blocked. The first check-in is allowed; check-out is always allowed. Enforced in the service and shown as a `pending` step on the kiosk and the phone.
- Admin: "Waiting for approval (N)" menu item under Volunteers (only while N > 0; opens the list's `?tab=pending` tab), Status column, Approval filter, Approve (row, bulk, view page).
- Settings (Check-in settings → Sign-up): `kiosk_signup_enabled` and `signup_requires_approval`, both on by default.
- Not built: emailing admins about new sign-ups (mail isn't configured), duplicate-name detection. (Both added 2026-12-23, below.)

## Status (2026-12-23): duplicate check, admins in DB, email, emailed sign-in codes

- Kiosk sign-up: `CheckInService::possibleMatches()` (first initial + first 3 letters of last name, swapped names, same email; active volunteers only). The kiosk shows a `signup-match` step ("Is one of these you?"); the offered ids are `#[Locked]` and checked. An exact active email match still reuses that record without asking.
- Admins: `users.is_admin`, `notify_signups`, `added_by`. `ADMIN_EMAILS` = owner admins (always allowed, not removable, auto-listed). Settings → Admins (`AdminResource`) adds/removes admins; "remove" clears `is_admin` (row kept). You can't remove yourself or an owner. Google login uses the pre-created row for the email.
- Sign-up notice: `VolunteerSignedUp` notification (mail) to admins with `notify_signups`, sent synchronously in `CheckInService::signUp`; failures are logged, never shown on the kiosk.
- Email: `App\Support\MailSettings`. Settings → Email stores SMTP in `settings` (password `Crypt`-encrypted) and overrides `MAIL_*`; applied when `mail.manager` is resolved. Security: starttls (scheme smtp, auto TLS), ssl (smtps), none (auto_tls off). "Send test email" sends to the signed-in admin. Not exposed as Home Assistant options; the Email page covers it.
- Emailed codes: `EmailCodeSignIn` + `volunteer_login_codes` (HMAC of email|code keyed with APP_KEY). 6 digits, 10 min, single use, newest code only, 5 tries per code, 5 sends per email per hour, 20 sends / 30 verifies per IP per hour. Same response whether or not the email is a volunteer. Hidden when the mailer is `log` or the `email_code_sign_in_enabled` toggle is off. Expired codes pruned daily.

## Status (2026-12-23): security review fixes

- `SecurityHeaders` middleware (appended globally): X-Frame-Options SAMEORIGIN, CSP `frame-ancestors 'self'; base-uri 'self'; object-src 'none'` (no script CSP: Filament/Livewire need inline scripts), nosniff, Referrer-Policy, Permissions-Policy, HSTS when secure.
- Volunteer phone sessions: `volunteer_devices` (sha256 token hash, 60 days). Session and cookie are checked against the row on every request; sign-out deletes it; ViewVolunteer "Sign out phones" deletes all for the email. Old v0.3.0 cookies are ignored.
- Emailed codes: `MAX_FAILURES_PER_DAY` (15) wrong codes per email per day -> no sends or verifies for that email for 24 h.
- `TRUSTED_PROXIES` default `App\Support\Proxies::DEFAULT` = 127.0.0.1, ::1, 172.16.0.0/12 (Docker + HA hassio network). HA option optional; the start-up log warns on `*`. Client IP comes from X-Forwarded-For (Cloudflare sets it); CF-Connecting-IP is not read.
- `session.secure` defaults to true when APP_URL is https.
- Kiosk `selectVolunteer` accepts only ids in the current search results; badge scans and "Is this you?" use the private `startFor`. `/kiosk/pair` throttled to 10/min per IP.
- HA image: `run.sh` starts as root (options.json, app key, chown of /data and the SQLite files), then runs artisan, the scheduler loop and FrankenPHP as www-data via `setpriv --no-new-privs`; no root process remains. Tested locally: fresh install, and upgrade from the published 0.3.0 image's root-owned /data.

## Status (2026-12-26): CSV import and legacy export

- Legacy backup: `LoveINC` DB, tables `CHKIN_MinistryAreas` (30), `CHKIN_Users_Names` (1,408; `CHKIN_Users_Names2` is an older copy), `CHKIN_CheckIN_Log` (73,904, Aug 2020 - Aug 2026). Check-ins store the ministry by name. Check-in IDs are negative (identity started below zero), so `legacy_id` columns are now signed. No volunteer emails exist in the old data. Old auto check-outs (comment `AutoCheckOut` / `Auto Clockout`, ~8.4k rows) recorded ~10.5 h.
- `docker/legacy/export-legacy-bak.sh`: throwaway mssql 2022 container, restore (logical names read from the backup), FOR JSON -> CSV via python. Output in the importer format.
- Filament importers (`app/Filament/Imports`): Ministry (legacy_id, then name), Volunteer (id, legacy_id, email; blank cells ignored), Visit (legacy_id; volunteer by legacy id or email; ministry by name incl. singular/plural; missing/invalid check-out or auto_checkout -> credit; `check_in_method` = import; updates volunteer last_checked_in_at). Tables: imports, failed_import_rows, notifications; panel `databaseNotifications()`.
- Queue: HA now uses `QUEUE_CONNECTION=database` with a `queue:work` loop in run.sh. PHP upload limit 25 MB (`zz-uploads.ini`).

## Next steps

1. Create the Google OAuth client and put `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`, then try a real admin login.
2. Review the UI in a browser (kiosk on a tablet or touch screen, admin on a phone for pairing).
3. Legacy data migration from SQL Server (`LoveINC` database) into the new tables using `legacy_id`. This needs access to the SQL Server or a backup. Check the ministry table name in `LoadMinistry()` in `Mod_Sql.vb`.
4. Report ideas from seslogin not built yet: activity heatmap, a daily email summary, an hours-by-category breakdown per volunteer.
5. Printable badges (barcode or QR of `badge_code`).
6. Later: volunteer self-service on phones; a "forgot to check out" prompt like seslogin's.
7. Deployment: image registry, ingress/tunnel, external MariaDB, backups (`mysqldump` replaces `/SQLBACKUP`).
