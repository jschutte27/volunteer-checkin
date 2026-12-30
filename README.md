# Volunteer Check-In

A web replacement for the Love INC Volunteer Check-In desktop app (VB.NET + SQL Server).

- **Kiosk** (`/kiosk`): volunteers scan a badge or type their name, choose the ministry they're serving in, answer any screening questions, and check in. The same flow checks them out.
- **Kiosk sign-up:** new volunteers tap "New here? Sign up" on the kiosk, enter their name (plus optional email and phone) and check in straight away. With "New sign-ups need approval" on, they can check in once; after that an admin must approve them (Volunteers shows a "waiting for approval" count). Both options are under Check-in settings.
- **Volunteer self check-in** (`/me`): volunteers sign in with Google or an email code, using the email on their volunteer record, and see a home screen with a **Check in** or **Check out** button and their recent check-ins. With **Let volunteers fix their recent check-ins** on (off by default), they can also change the ministry and times of a recent check-in, or add one they forgot (**Manually Add Time**), either with start and end times or as a number of hours ("hours only": stored from midnight that day and shown without times); those are marked on the Check-ins list (**Changed by volunteer** column and filter). Several volunteers can share one email (a family); they pick who is checking in. Each volunteer needs **Allow remote sign-in** switched on in their record (off by default; the kiosk works either way), and the whole feature can be turned off under Check-in settings.
- **Admin** (`/admin`): Who is here, check-in history, volunteers, ministries, screening questions, the kiosk announcement, and paired kiosks. Sign-in is Google only, limited to an allow-list.
- **Kiosk pairing:** a new kiosk shows a QR code. An admin scans it on a phone, signs in, types the 6-character code shown on the kiosk and approves the device. The kiosk then gets a long-lived device cookie that only works for the kiosk screens, and admins can revoke it.

Stack: Laravel 13, Filament 5, Livewire 4, MariaDB, FrankenPHP, Docker. See [docs/HANDOFF.md](docs/HANDOFF.md) for background and decisions.

## Local development

You need Docker only. PHP and Composer run inside the container.

```bash
cp .env.example .env
docker compose build
docker compose up -d                                  # app on http://localhost:8080
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed    # demo ministries, volunteers, a question
docker compose exec app php artisan test
```

- `COMPOSE_PROFILES=local-db` in `.env` starts the MariaDB container (`db`, reachable from the host on port 3307). To use an external database instead, clear `COMPOSE_PROFILES` and set the `DB_*` values.
- The `scheduler` service runs the auto check-out every 15 minutes. The `queue` service runs queued jobs.
- Run Artisan or Composer with `docker compose exec app php artisan …` or `docker compose exec app composer …`.
- **Email:** the `mailpit` service catches all outgoing mail; open http://localhost:8025 to read it. The `.env.example` mail settings already point at it (`MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025`). With an older `.env`, either change those three values, or enter host `mailpit`, port `1025`, security *None* under **Settings → Email** in the admin panel.

### Testing the kiosk locally

1. Open http://localhost:8080/kiosk. It redirects to the pairing screen.
2. Open the URL from the QR code (or scan it) in another browser, sign in, enter the code, and approve.
3. The first browser switches to the check-in screen within a few seconds.

Demo badges: `V0001` (Jane Doe) and `V0002` (John Smith).

## Google sign-in setup

1. In Google Cloud Console, go to **APIs & Services → Credentials → Create OAuth client ID** and choose **Web application**.
2. Under **Authorised redirect URIs**, add `https://<your-host>/auth/google/callback`. For local use also add `http://localhost:8080/auth/google/callback`.
3. Put the client ID and secret in `.env` as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
4. List at least one admin in `ADMIN_EMAILS`, comma-separated. These "owner" admins can always sign in and can't be removed in the UI. Other admins are added under **Settings → Admins** in the admin panel. Access is checked on every request, so removing an admin takes effect immediately.
5. **OAuth consent screen:** volunteers use ordinary Google accounts (gmail.com and others), so set the app's audience to **External** and **publish** it ("In production"). While it's in "Testing", only the test users you list can sign in. The app asks only for basic profile and email, so publishing doesn't need Google's verification review.

Admins and volunteers use the same Google client. A volunteer sign-in never grants admin access; admin access comes only from `ADMIN_EMAILS` or **Settings → Admins**.

Volunteers without a Google account can sign in at `/me` with a one-time code sent to their email (see Email below).

## Production

Build the self-contained image:

```bash
docker build --target prod -t volunteer-checkin:prod -f docker/Dockerfile .
```

- The container listens on plain HTTP **:8080** as a non-root user. Put the ingress/tunnel (which terminates HTTPS) in front of it, and set `APP_URL=https://…`.
- Pass all settings as environment variables: `APP_KEY`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`, `GOOGLE_*`, `ADMIN_EMAILS`. Session cookies are secure-only automatically when `APP_URL` is https. Never bake `.env` into the image. The build deletes it.
- Set `RUN_MIGRATIONS=true` on one instance to run migrations at start-up, or run `php artisan migrate --force` as a separate job.
- Run the same image a second time with the command `php artisan schedule:work` for the scheduler (auto check-out), and a third time with `php artisan queue:work --tries=3 --timeout=300` for background jobs (CSV imports), with `QUEUE_CONNECTION=database`.
- Health check: `GET /up`.

## Home Assistant

The repo is also a Home Assistant app (add-on) repository. In Home Assistant go to **Settings → Apps → App store → ⋮ → Repositories** and add `https://github.com/jschutte27/volunteer-checkin`, then install **Volunteer Check-In**. Setup steps are in [homeassistant-app/DOCS.md](homeassistant-app/DOCS.md).

- Settings come from the app's Configuration tab (`/data/options.json`). `docker/ha/run.sh` turns them into env vars, keeps a generated `APP_KEY` in `/data`, runs migrations and starts the web server and scheduler in one container.
- Database: SQLite in `/data` by default (included in HA backups), or the official MariaDB app, or an external server.
- Image: `ghcr.io/jschutte27/volunteer-checkin-ha:<version>` for amd64 (64-bit Intel/AMD) only. Built by CI from the `ha` target in `docker/Dockerfile`.
- **Releasing** (Home Assistant only installs released versions):
  1. Bump `version` in `homeassistant-app/config.yaml` and add a CHANGELOG entry, then merge the pull request into `main` (pull requests run the tests).
  2. Create a GitHub release with the matching tag, e.g. `gh release create v0.2.0 --generate-notes`.
  3. CI publishes `volunteer-checkin-ha:0.2.0` and production `volunteer-checkin:0.2.0`, `:0.2` and `:latest` in a few minutes. The build fails if the tag and `config.yaml` disagree.
- Merging to `main` doesn't build images; only releases do, so `:latest` is always the newest release. To build the current `main` without releasing, use **Actions → Docker image → Run workflow** (publishes `:main`).

## Settings

**In the admin panel** (Settings menu, stored in the database):

- **Branding:** logo (PNG, JPG, WebP or GIF, up to 1 MB), title and tagline, shown on the kiosk and admin panel. The logo is stored in the database, so containers need no shared storage.
- **Admins:** who can use the admin panel, and whether each admin gets an email when someone signs up on a kiosk. Admins sign in with Google using the address entered here.
- **Email:** the SMTP server for outgoing mail (sign-in codes, sign-up notices), with a **Send test email** button. Saved values override the `MAIL_*` environment variables; the password is stored encrypted with `APP_KEY`. With no SMTP server, mail is only written to the log and the emailed-code sign-in is hidden.
- **Check-in settings:** the values below. The env variables are only defaults until someone saves the page. It also has the **messages** shown after checking in or out (kiosk and `/me`, and spoken if that's on), with `{first_name}`, `{last_name}`, `{name}` and `{ministry}` placeholders. Blank means the built-in text.

| Setting | Env default | Meaning |
|---|---|---|
| Auto check-out after | `CHECKIN_AUTO_CHECKOUT_MINUTES` (620) | Open visits older than this are closed automatically |
| Time credited for an auto check-out | `CHECKIN_AUTO_CHECKOUT_CREDIT_MINUTES` (60) | Hours counted for a visit closed automatically |
| Kiosk stays paired without use for | `KIOSK_TOKEN_TTL_DAYS` (30) | How long a kiosk stays paired without being used |
| Pairing QR code valid for | `KIOSK_PAIRING_TTL_MINUTES` (10) | How long a pairing QR code is valid |
| Kiosk returns to start after | `KIOSK_IDLE_RESET_SECONDS` (60) | Idle time before the kiosk resets |
| Result screen shows for | `KIOSK_DONE_SECONDS` (6) | How long "Welcome" / "Checked out" stays up before the start screen (Done or Enter returns sooner) |
| Number badges automatically | `CHECKIN_AUTO_BADGE_NUMBERS` (true) | A volunteer saved without a badge code (added, edited, signed up on the kiosk or imported) gets the next number |
| Badge numbers start at | `CHECKIN_BADGE_NUMBER_START` (6000) | First number handed out; after that, one more than the highest numeric badge code at or above it. The old app's badges (its volunteer IDs) are below 6000 |
| Play a tone | `KIOSK_TONES_ENABLED` (true) | Chime after check-in/out (lower tone if screening fails) |
| Read the heading out loud | `KIOSK_SPEAK_HEADING` (true) | Speaks the heading after check-in/out, e.g. "Welcome, Ana!" (browser text-to-speech; the voice depends on the device) |
| Read the message out loud | `KIOSK_SPEAK_MESSAGE` (true) | Speaks the message below the heading. `KIOSK_SPEECH_ENABLED=false` (older) turns both off |
| Volume | `KIOSK_AUDIO_VOLUME` (80) | Percent, for tones and speech |
| Speaking speed | `KIOSK_SPEECH_RATE` (100) | Percent of normal speed |
| Let volunteers fix their recent check-ins | `CHECKIN_SELF_EDIT_ENABLED` (false) | On `/me`, volunteers can change their recent finished check-ins and add forgotten ones (no overlaps, not in the future, no longer than the auto check-out limit) |
| Volunteers can fix check-ins from the last | `CHECKIN_SELF_EDIT_DAYS` (7) | How far back, counting today |
| Allow sign-in with email code | `CHECKIN_EMAIL_CODE_SIGN_IN_ENABLED` (true) | Volunteers can sign in at `/me` with a 6-digit code emailed to them (expires in 10 minutes, single use, 5 tries, rate limited) |

**Environment only** (security- or deployment-related):

| Variable | Meaning |
|---|---|
| `ADMIN_EMAILS` | Owner admins: always allowed into `/admin` and not removable in the panel, so nobody can lock everyone out. Add other admins under Settings → Admins. |
| `MAIL_*` | Default SMTP settings (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`). Optional: the Email page can set them instead. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Google sign-in |
| `APP_TIMEZONE` | Local timezone. Times are stored in it, and reports group days by it. |
| `TRUSTED_PROXIES` | Proxies whose `X-Forwarded-*` headers are trusted, comma-separated IPs/CIDRs. Default: localhost and Docker networks (`172.16.0.0/12`), which covers a proxy or tunnel container (and Home Assistant's NGINX proxy and Cloudflared apps). List a proxy on another host explicitly. Avoid `*`: anyone who can reach the port directly could fake their IP. |

## Importing data

**Ministries**, **Volunteers** and **Check-ins** each have an **Import CSV** button. Filament matches CSV columns to fields by header name, and you can change the mapping before importing. Imports run in the background; the bell menu reports when one finishes, with a download of any rows that failed and why. Import in that order: check-ins refer to volunteers and ministries.

**Volunteers → Export CSV** downloads the volunteers the list is showing (current tab, filters and search) in the import format. Edit it in a spreadsheet and import it again to update those volunteers: rows are matched by `id`. Blank cells don't clear values, and spreadsheets may drop leading zeros from badge codes, so check those before importing.

| File | Columns | Matched to existing records by |
|---|---|---|
| Ministries | `name` (required), `category`, `active`, `legacy_id` | `legacy_id`, then name |
| Volunteers | `first_name`, `last_name` (required for new), `email`, `cell_phone`, `home_phone`, `emergency_contact_name`, `emergency_contact_phone`, `badge_code`, `comment`, `active`, `remote_login`, `default_ministry` (name), `legacy_id`, `id` | `id`, then `legacy_id`, then `badge_code`, then email |
| Check-ins | `checked_in_at` (required), `checked_out_at`, `volunteer_legacy_id` or `volunteer_email`, `ministry` (name), `auto_checkout` (1/0), `comment`, `legacy_id` | `legacy_id` |

- Re-importing the same file updates records instead of duplicating them. Blank cells never clear existing values, so a file with just `legacy_id` and `email` adds emails to existing volunteers.
- Imported volunteers count as approved. Times are read in `APP_TIMEZONE`.
- A check-in with no check-out time (or one before the check-in) is closed like an auto check-out (check-in + the auto check-out credit), and so are rows marked `auto_checkout` unless you turn that option off.
- Ministry names match regardless of case and singular/plural ("computer" finds "Computers").

### From the legacy SQL Server app

`docker/legacy/export-legacy-bak.sh "/path/to/backup.bak" ./legacy-export` restores a backup of the old `LoveINC` database in a temporary SQL Server container (Developer edition) and writes `ministries.csv`, `volunteers.csv` and `checkins.csv` in the format above, then removes the container. It needs Docker and python3, and reads only the check-in tables.

- Badges printed for the old app carry the volunteer's old ID (its kiosk looked numeric scans up by ID; the database has no separate badge field). The export puts that ID in `badge_code`, so old badges keep working at the new kiosk. For a `volunteers.csv` without that column, map `legacy_id` to the badge code field when importing.
- The old app had no volunteer emails: imported volunteers can use the kiosk straight away, but need an email added before they can sign in themselves.
- The old auto check-out recorded about 10.5 hours per visit. By default those visits get the auto check-out credit instead (an option on the Check-ins import).
- The CSVs contain personal details. Keep them out of git (`/legacy-export/` and `*.bak` are ignored) and delete them after importing.

## Reports

**Admin → Reports.** Pick a period (preset or custom range) and optionally one or more ministries. **Only volunteers with hours** (on by default) leaves rows that would show 0.0 hours (under 3 minutes) out of the volunteer reports; turn it off to include them and list every active volunteer too. The page shows:

- total hours, visits, volunteers and days with activity
- a chart of visits and hours per day
- hours by volunteer, by volunteer and ministry (one row per volunteer per ministry), by ministry and by day; each table can be downloaded as CSV. The tables start collapsed: click a heading to open it
- **Download all visits (CSV):** one row per check-in
- **Print:** opens a printable page in a new tab with the same filters and every row of each report (no paging). Tick the reports to include (remembered on that browser), then **Print**, or choose "Save as PDF" in the print dialog. Each long report starts on a new page, and column headings repeat on every page

Hours count only completed visits that passed screening. Visits belong to the period by their check-in time. Each volunteer's page shows their totals and full check-in history. The volunteer list has a **Not seen in** filter for finding volunteers who have stopped coming.
