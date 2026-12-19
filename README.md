# Volunteer Check-In

A web replacement for the Love INC Volunteer Check-In desktop app (VB.NET + SQL Server).

- **Kiosk** (`/kiosk`): volunteers scan a badge or type their name, choose the area they're serving in, answer any screening questions, and check in. The same flow checks them out.
- **Admin** (`/admin`): Who is here, check-in history, volunteers, areas, screening questions, the kiosk announcement, and paired kiosks. Sign-in is Google only, limited to an allow-list.
- **Kiosk pairing:** a new kiosk shows a QR code. An admin scans it on a phone, signs in, types the 6-character code shown on the kiosk and approves the device. The kiosk then gets a long-lived device cookie that only works for the kiosk screens, and admins can revoke it.

Stack: Laravel 13, Filament 5, Livewire 4, MariaDB, FrankenPHP, Docker. See [docs/HANDOFF.md](docs/HANDOFF.md) for background and decisions.

## Local development

You need Docker only. PHP and Composer run inside the container.

```bash
cp .env.example .env
docker compose build
docker compose up -d                                  # app on http://localhost:8080
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed    # demo areas, volunteers, a question
docker compose exec app php artisan test
```

- `COMPOSE_PROFILES=local-db` in `.env` starts the MariaDB container (`db`, reachable from the host on port 3307). To use an external database instead, clear `COMPOSE_PROFILES` and set the `DB_*` values.
- The `scheduler` service runs the auto check-out every 15 minutes. The `queue` service runs queued jobs.
- Run Artisan or Composer with `docker compose exec app php artisan …` or `docker compose exec app composer …`.

### Testing the kiosk locally

1. Open http://localhost:8080/kiosk. It redirects to the pairing screen.
2. Open the URL from the QR code (or scan it) in another browser, sign in, enter the code, and approve.
3. The first browser switches to the check-in screen within a few seconds.

Demo badges: `V0001` (Jane Doe) and `V0002` (John Smith).

## Google sign-in setup

1. In Google Cloud Console, go to **APIs & Services → Credentials → Create OAuth client ID** and choose **Web application**.
2. Under **Authorised redirect URIs**, add `https://<your-host>/auth/google/callback`. For local use also add `http://localhost:8080/auth/google/callback`.
3. Put the client ID and secret in `.env` as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
4. List the admin accounts in `ADMIN_EMAILS`, comma-separated. Access is checked on every request, so removing an address takes effect immediately.

## Production

Build the self-contained image:

```bash
docker build --target prod -t volunteer-checkin:prod -f docker/Dockerfile .
```

- The container listens on plain HTTP **:8080** as a non-root user. Put the ingress/tunnel (which terminates HTTPS) in front of it, and set `APP_URL=https://…`.
- Pass all settings as environment variables: `APP_KEY`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`, `GOOGLE_*`, `ADMIN_EMAILS`, `SESSION_SECURE_COOKIE=true`. Never bake `.env` into the image. The build deletes it.
- Set `RUN_MIGRATIONS=true` on one instance to run migrations at start-up, or run `php artisan migrate --force` as a separate job.
- Run the same image a second time with the command `php artisan schedule:work` for the scheduler (auto check-out).
- Health check: `GET /up`.

## Settings

| Variable | Default | Meaning |
|---|---|---|
| `ADMIN_EMAILS` | | Google accounts allowed into `/admin` |
| `CHECKIN_AUTO_CHECKOUT_MINUTES` | 620 | Open visits older than this are closed automatically |
| `KIOSK_TOKEN_TTL_DAYS` | 30 | How long a kiosk stays paired without being used |
| `KIOSK_PAIRING_TTL_MINUTES` | 10 | How long a pairing QR code is valid |
| `KIOSK_IDLE_RESET_SECONDS` | 60 | Idle time before the kiosk returns to the start screen |
| `TRUSTED_PROXIES` | `*` | Proxies whose `X-Forwarded-*` headers are trusted |
