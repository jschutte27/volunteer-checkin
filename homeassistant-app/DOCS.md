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
| Admin Google accounts | Google accounts allowed into `/admin`. |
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
- **mariadb_addon:** install and start the official **MariaDB** app first. Credentials are picked up automatically, and a `volunteer_checkin` database is created (change it with *Database name*).
- **external:** set host, port, name, user and password of your own MariaDB/MySQL server.

Switching databases does not copy data across.

## Access

The app listens on port **8080** (change the host port under *Network*).

- Locally: `http://<home-assistant-ip>:8080/kiosk` and `/admin`.
- From the internet: point your tunnel or reverse proxy (for example the Cloudflared app) at `http://<home-assistant-ip>:8080`, and set *Public URL* to the public `https://` address. Sign-in cookies are marked secure when the Public URL is `https://`, so use that address (not the local IP) to sign in.

## Volunteers checking in on their phone

Volunteers open `<Public URL>/me` (or just the Public URL) on their phone and sign in with Google. The email on their volunteer record must match their Google account. Family members can share one email; they choose who is checking in. Turn this off under **Settings → Check-in settings** in the admin panel.

## Kiosk setup

Open `/kiosk` on the kiosk device. It shows a QR code: scan it with your phone, sign in, enter the code shown and name the kiosk.

## Data and backups

Everything (the database when using sqlite, and the generated application key) is kept in the app's `/data` folder, which Home Assistant backs up. Don't delete `app_key`: it encrypts sessions and kiosk pairings.
