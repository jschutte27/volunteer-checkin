# Volunteer Check-In

## Install

1. In Home Assistant go to **Settings → Apps → App store**, open the **⋮** menu, choose **Repositories**, and add:
   `https://github.com/jschutte27/volunteer-checkin`
2. Find **Volunteer Check-In** in the store and install it.
3. Fill in the **Configuration** tab (below), then start the app and check the **Log** tab.

## Configuration

| Option | What to enter |
|---|---|
| Public URL | The address people use, e.g. `https://checkin.example.org`. Must match what the browser shows. |
| Admin Google accounts | Owner admins: always allowed into `/admin`. Add more admins later in the admin panel under **Settings → Admins**. |
| Google client ID / secret | From Google Cloud Console (see below). |
| Database | `sqlite` (default, stored with the app), `mariadb_addon` (the official MariaDB app), or `external`. |
| Timezone | Leave empty to use Home Assistant's. |

### Google sign-in

1. Google Cloud Console → **APIs & Services → Credentials → Create OAuth client ID** → **Web application**.
2. Authorised redirect URI: `<Public URL>/auth/google/callback`.
3. Copy the client ID and secret into the configuration and restart the app.
4. **OAuth consent screen:** volunteers use ordinary Google accounts (gmail.com and others), so set the app's audience to **External** and **publish** it ("In production"). While it's in "Testing", only the test users you list can sign in. The app asks only for basic profile and email, so publishing doesn't need Google's verification review.

### Database choices

- **sqlite:** nothing else to set up. The database lives in the app's data folder and is included in Home Assistant backups. The app stops for a moment during backups so the copy is consistent.
- **MariaDB app with its own login (recommended if you use MariaDB):** in the official **MariaDB** app's configuration, add the database (e.g. `checkin`) under *databases*, a user under *logins*, and a *rights* entry giving that user the database. Restart the MariaDB app. Then here choose `external` with host `core-mariadb`, port `3306`, and that database name, user and password. The app only gets access to its own database.
- **mariadb_addon:** uses the MariaDB app's built-in service account automatically (it has full access to every database on that server). Install and start the official **MariaDB** app first. A `volunteer_checkin` database is created; set *Database name* to use another one, e.g. `checkin`.
- **external:** set host, port, name, user and password of your own MariaDB/MySQL server.

Switching databases does not copy data across.

## Access

The app listens on port **8080** (change the host port under *Network*).

- Locally: `http://<home-assistant-ip>:8080/kiosk` and `/admin`.
- From the internet: point your tunnel or reverse proxy (for example the Cloudflared app) at `http://<home-assistant-ip>:8080`, and set *Public URL* to the public `https://` address. Sign-in cookies are marked secure when the Public URL is `https://`, so use that address (not the local IP) to sign in.
- **Trusted proxies:** leave empty. The NGINX proxy and Cloudflared apps are then trusted automatically, so the app sees visitors' real IP addresses (from `X-Forwarded-For`), and nobody connecting to port 8080 directly can fake theirs. If you installed an earlier version, the option may still say `*`: clear it. If your proxy runs on another machine, enter its IP address.

## New volunteers signing up on the kiosk

The kiosk start screen has a **New here? Sign up** button. New volunteers enter their name (email and phone are optional) and check in right away. If **New sign-ups need approval** is on, they can check in once; after that they're asked to see a staff member until an admin approves them. While anyone is waiting, the menu shows **Waiting for approval** with a count; click it to see just those volunteers. Both switches are under **Settings → Check-in settings → Sign-up**. If the name looks like an existing volunteer's, the kiosk first asks "Is one of these you?" to avoid duplicates. Admins can get an email about each sign-up (Settings → Admins).

## Email

To send email (sign-in codes, sign-up notices to admins), enter your SMTP server in the admin panel under **Settings → Email** and use **Send test email**. Until then, mail is only written to the app's log.

## Volunteers checking in themselves

Volunteers open `<Public URL>/me` (or just the Public URL) on any device and sign in with Google or, once email is set up, with an email code. The email on their volunteer record must match. Family members can share one email; they choose who is checking in. Turn this off under **Settings → Check-in settings** in the admin panel.

## Importing data

**Ministries**, **Volunteers** and **Check-ins** in the admin panel each have an **Import CSV** button (import in that order). Imports run in the background, and the bell menu shows the result. See the project README for the CSV columns and for exporting data from the old SQL Server check-in app. Files up to 25 MB can be uploaded.

## Kiosk setup

Open `/kiosk` on the kiosk device. It shows a QR code: scan it with your phone, sign in, enter the code shown and name the kiosk.

## Data and backups

Everything (the database when using sqlite, and the generated application key) is kept in the app's `/data` folder, which Home Assistant backs up. Don't delete `app_key`: it encrypts sessions and kiosk pairings.
