# Changelog

## 0.5.4

- Check-ins show which kiosk was used: **In via** and **Out by** read e.g. "Kiosk - Front desk" on the Check-ins list, the volunteer's page, the check-in's page and the visits CSV. The kiosk used to check out is now recorded too, since it can differ from the check-in kiosk. Check-outs from before this update just say "Kiosk".

## 0.5.3

- `/me` shows your hours **this month**, **last month** and **this year**.
- "Add a check-in I forgot" is now **Manually Add Time**, next to the Check in / Check out button with "or" between them (when volunteers may fix their check-ins).

## 0.5.2

- Volunteers fixing their check-ins on `/me` can enter a **number of hours** instead of start and end times (e.g. 2.5 or 2:30). These "hours only" check-ins are stored from midnight that day and shown as "Hours only" instead of times on the Check-ins list, the volunteer's page and `/me`. The visits CSV has an "Hours only" column. A day can't add up to more than 24 hours. Admins can turn the flag off on the check-in's edit page after entering real times.

## 0.5.1

- Volunteer import also matches existing volunteers by badge code (after `id` and `legacy_id`, before email), so a spreadsheet keyed by badge number updates those volunteers instead of failing as duplicates.

## 0.5.0

- Admin tables offer 100 rows per page, and each table remembers the rows per page you picked, on your account (it used to reset when you signed out).
- `/me` now opens on a home screen: a **Check in** or **Check out** button, and your recent check-ins with times and hours.
- New setting **Let volunteers fix their recent check-ins** (Check-in settings → Volunteer sign-in, off by default) with **Volunteers can fix check-ins from the last** (7 days). Volunteers can change the ministry and times of a recent finished check-in, or add one they forgot. Times are checked: no overlaps, not in the future, and no longer than the auto check-out limit. Check-ins stopped by screening can't be changed. The Check-ins list has a **Changed by volunteer** column and filter, and added ones show "Added by volunteer" under In via.
- **Export CSV** on the Volunteers list: downloads the volunteers shown (tab, filters and search) in the import format, so you can edit the file and import it to update them.

## 0.4.9

- Volunteers list: "Approve selected" only shows when someone is waiting for approval.
- Clearer bulk edit labels: "Set remote sign-in on or off" and "Set active or inactive", in a wider menu so they fit on one line.

## 0.4.8

- Bulk edit on the Volunteers list: tick volunteers, then **Bulk edit** to set remote sign-in, the default ministry (or clear it), or active/inactive for all of them, or to delete them.
- Deleting a volunteer (bulk or from their page) no longer deletes their check-ins: they move to a single **Deleted volunteer** record, so the hours stay in reports and totals. That record is created the first time it's needed. It's inactive, can't check in, and can't be deleted or bulk-edited.

## 0.4.7

- New report **Hours by volunteer and ministry**: one row per volunteer per ministry, with hours, visits and last visit. It follows the Reports page's period and ministry filters, can be searched and sorted, and downloads as CSV.
- New Reports filter **Only volunteers with hours** (on by default): the volunteer reports leave out rows that would show 0.0 hours (under 3 minutes, usually a check-in and straight back out). Turn it off to include them, and every active volunteer in "Hours by volunteer".
- **Print** button on Reports: a printable page with the same filters and every row of each report. Checkboxes choose which reports to include (remembered on that browser); print it or save it as a PDF. "Hours by volunteer and ministry" lists the volunteer on every row (once per ministry), with a total at the bottom.
- The report tables on the Reports page start collapsed, so the page stays short. Click a heading to open it. The dashboard is unchanged.

## 0.4.6

- Automatic badge numbers: a volunteer saved without a badge code gets the next number, whether added or edited by staff, signed up on the kiosk, or imported. New **Badges** section under Check-in settings to turn this off and set the starting number (default 6000, above the old app's badge numbers). The next number is one more than the highest numeric badge code at or above the start.

## 0.4.5

- Volunteers have an **Allow remote sign-in** switch. Only volunteers with it on can sign in with Google or an email code to check in on their own device; turning it off also signs out their devices. The kiosk works for everyone. There's a column and filter on the Volunteers list.
- **It's off by default**, including for kiosk sign-ups. On update, it's switched on only for volunteers currently signed in on a device; turn it on for anyone else who should use self check-in.
- Volunteers have an emergency contact name and phone number. Both can be imported from the volunteers CSV, as can `remote_login`.
- The kiosk list's "Rename" action is now "Edit".
- Fix: badge scanners that send "Enter, code, Enter" no longer lose the code. An Enter in an empty box is ignored, and the box stays typeable while a lookup runs.
- Fix: Google sign-in failed on MariaDB for accounts with a very long profile picture URL ("Data too long for column 'avatar_url'"). The column now holds long URLs; the update runs its migration automatically.

## 0.4.4

- New setting "Result screen shows for" (Check-in settings, default 6 seconds): how long the kiosk shows "Welcome" or "Checked out" before returning to the start screen.
- The Done button on that screen is focused, so pressing Enter finishes straight away.

## 0.4.3

- "Where are you serving": the volunteer's default ministry is listed first (marked "Your usual") and preselected, so pressing Enter continues. Without a default, their last ministry is preselected.
- The Check out button is focused when a checked-in volunteer is selected, so pressing Enter (or scanning their badge) checks them out.
- Custom check-in and check-out messages (Settings → Check-in settings → Messages), with `{first_name}`, `{last_name}`, `{name}` and `{ministry}` placeholders. Shown on the kiosk and /me, and spoken when that's on.
- Kiosk audio: separate switches to read the heading and the message out loud (they replace "Read the result out loud" and start with its value).

## 0.4.2

- Check-ins list: filter by duration (at least / at most, in hours) and by how the visit ended ("Out by", including "Still here"). The Duration column can be sorted.
- Old badges work at the kiosk: badges from the old app carry the old volunteer ID. The legacy export now writes it as `badge_code`.

## 0.4.1

- Fix large CSV imports (e.g. years of check-ins) failing on MariaDB/MySQL with "MySQL server has gone away": the import's background jobs are now queued in batches instead of one oversized statement.

## 0.4.0

- **Import CSV** for ministries, volunteers and check-ins (runs in the background; the new bell menu shows results and failed rows). Includes a script to export data from the old SQL Server check-in app.
- The app now runs a background worker for imports.
- Check-in source label "Phone" is now "Self"; imported visits show as "Imported".

## 0.3.2

- Announcements (the kiosk's welcome box) can use text colors: pick from preset colors, including your theme color, or any custom color.
- Volunteer sign-in wording no longer mentions phones: **Sign in with Google** and **Sign in with email code** sit side by side, and the admin action is now **Sign out everywhere**.
- Fix the email code sign-in not appearing on `/me` when SMTP is set up under Settings → Email (it only appeared with `MAIL_*` environment variables).
- Fix `mariadb_addon` database mode failing with "Access denied for user 'service'" when Home Assistant uses IPv6: the app now connects to the MariaDB app over IPv4.
- Clicking the pending count in the menu (**Waiting for approval**) opens the volunteer list filtered to those sign-ups. The list also has a **Waiting for approval** tab.

## 0.3.1

Security hardening:

- Security headers on every page: the app can't be framed by other sites (clickjacking), plus `nosniff`, a referrer policy and HSTS over https.
- Phone sign-ins are now revocable: signing out ends that phone's access everywhere, and admins can **Sign out phones** on a volunteer's page. Volunteers need to sign in again once after this update.
- Emailed codes: after 15 wrong codes in a day, code sign-in pauses for that email for a day (Google sign-in still works).
- Trusted proxies now default to Docker networks (the NGINX proxy and Cloudflared apps) instead of `*`. Clear the option if it still says `*`.
- Session cookies are secure-only automatically when the Public URL is https.
- The kiosk only lets you pick people shown for the current search; the pairing page is rate limited.
- The app now runs as an unprivileged user instead of root (only the start-up step that reads the configuration runs as root). Existing data is handed over automatically.

## 0.3.0

- New volunteers can sign up on the kiosk. Optional approval: a new sign-up can check in once, then needs an admin to approve them. Both are switchable under Check-in settings → Sign-up.
- Sign-up asks "Is one of these you?" when the name is similar to an existing volunteer's (or first and last name are swapped).
- Admins are managed in the admin panel (Settings → Admins). The configured admin accounts are still always allowed. Each admin can choose to get an email for new sign-ups.
- Email: set an SMTP server under Settings → Email, with a test button.
- Volunteers can sign in on their phone with a 6-digit code emailed to them, so any email provider works, not just Google.
- Wider "Hours by ministry" on the dashboard; "By day" on its own row in Reports.

## 0.2.0

- Volunteers can check in and out on their own phone at `/me`, signing in with the Google account that matches the email on their volunteer record. Family members sharing an email choose who is checking in. Can be turned off under Check-in settings.
- Each visit records how it started (kiosk, phone or admin), shown in the check-ins list, volunteer history and the visits CSV.
- Wider volunteer and visit pages in the admin panel.
- Note: the Google OAuth consent screen must be External and published so volunteers' personal Google accounts can sign in.

## 0.1.0

- First Home Assistant app release: kiosk check-in/out, QR kiosk pairing, Google admin sign-in, reports with CSV export, branding and settings pages.
