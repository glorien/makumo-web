# Makumo HEMS – APK Download Portal

A small PHP portal with login where signed-in users can download the Android APKs of the Makumo HEMS app. Releases are read live from the GitHub Releases of the app repository.

## How it works

- **Login** uses sessions and bcrypt password hashes. There is no database: fixed users live in `config/users.php` (uploaded by hand), invited users in `config/users.json` (written by the portal).
- **User management:** Admins (users in `config/users.php` with `'admin' => true`) see a "Nutzer" button that opens `admin.php`. There they invite a user by name and email. The portal shows a one-time link (`/invite?t=…`, valid for 48 hours) that the admin sends on themselves, e.g. by messenger; no email is sent. The invitee sets their own password via the link and is signed in. Only a SHA-256 hash of the token is stored. "Neuer Link" issues a fresh link for an invited user (expired invitation or forgotten password; the old password keeps working until the new one is set). "Löschen" removes an invited user and ends their open sessions. Fixed users from `config/users.php` cannot be changed on this page, and admin rights can only come from that file.
- **Login protection:** CSRF tokens on login and logout (logout is POST only). After 5 failed attempts from one IP, login is blocked for 15 minutes (`cache/login_attempts/`, one file per hashed IP). Opening the login page deletes the files of all IPs whose 15 minutes have passed.
- **Releases** are fetched from the GitHub API (`/repos/{owner}/{repo}/releases`). Only published releases (no drafts) with at least one `.apk` asset are shown, along with the first 5 lines of the changelog and the GitHub download count.
- **Cache:** The API response is stored in `cache/releases-v3.json` for 5 minutes. If the API fails, the expired cache is used instead.
- **Clean URLs:** Pages are addressed without extension (`/login`, `/downloads`, `/admin`, …). `.htaccess` maps them to the PHP files via mod_rewrite and answers old URLs with extension (`/login.php`, `/index.php`) with a 301 to the clean form; POST requests to old URLs are served directly instead, since a redirect would drop the form data.
- **Downloads** go through `download.php`, which works with private repositories: it checks the login, accepts only assets from the release list, requests a short-lived signed URL from GitHub and redirects the browser there. The token never leaves the server and APK traffic does not pass through the web space.
- **Download log:** Every download is appended to `logs/downloads.log` (tab-separated: time, user email, tag, file name, IP). In entries older than 90 days (`DOWNLOAD_LOG_RETENTION_DAYS` in `includes/download_log.php`), email and IP are replaced with `-`. The lines themselves stay, so the download counts do not change. This runs at most once a day, triggered by a download or by opening the download page; `logs/downloads.lock` holds the date of the last run.
- **UI:** Design system "Luminous Flux" from the app repository (violet canvas, amber for the server app, cyan for the client app), Tailwind (prebuilt `assets/tailwind.css`), Material Symbols icons (self-hosted, see [Updating the icon font](#updating-the-icon-font)), German language. The pages load nothing from third-party servers, so visitors' IP addresses are not passed on. Text uses the app's "Outfit" type theme: the same static Outfit cuts (Light, Regular, Medium) are self-hosted in `assets/fonts/`, and the Tailwind weight scale is mapped like the app (`bold`/`semibold` → 500, `medium` → 400). Assets whose file name contains `server` or `client` get the matching app card.

## Structure

| Path | Contents |
|---|---|
| `index.php` | Redirects to `/downloads` or `/login` depending on login state |
| `login.php` / `logout.php` | Sign in and sign out |
| `admin.php` | User management for admins: invite, new link, delete |
| `invite.php` | Invitation link target: invitee sets their password |
| `downloads.php` | List of releases with APK download buttons |
| `download.php` | Download proxy: checks login, logs and redirects to GitHub |
| `includes/auth.php` | Session handling, login, logout, admin check |
| `includes/users.php` | User store (`config/users.php` + `config/users.json`), invitation tokens |
| `includes/github.php` | GitHub API requests, cache, signed download URLs, formatting |
| `includes/download_log.php` | Download log: append entries, anonymise old ones |
| `includes/layout.php` | HTML head, navigation, footer |
| `assets/tailwind.css` | Prebuilt Tailwind CSS (generated, do not edit) |
| `assets/style.css` | Additional styles |
| `assets/icons.css` | Icon font definition |
| `assets/fonts/outfit-*.ttf` | Outfit font, copied from the app repository's `ui-shared/src/main/res/font/` (SIL Open Font License 1.1) |
| `assets/fonts/material-symbols-outlined.woff2` | [Material Symbols](https://github.com/google/material-design-icons) Outlined by Google, subset from Google Fonts with only the icons used here (Apache License 2.0) |
| `assets/logo*.svg` | Kangaroo logos (brand, server, client), copied from the app repository's `docs/assets/` |
| `tailwind.config.js`, `assets/tailwind.input.css` | Tailwind build input |
| `config/*.php.example` | Configuration templates |
| `site/` | Static website for makumo.de, independent of the portal (see [Website makumo.de](#website-makumode)) |
| `scripts/create-user.php` | Generates password hashes (CLI only) |
| `scripts/router.php` | Router for the PHP built-in server (clean URLs locally) |

## Requirements

- PHP 8.0+ with the `curl` extension
- Apache with `.htaccess` enabled, mod_rewrite (clean URLs) and mod_alias (returns 404 for `config/`, `cache/`, `includes/`, `scripts/`, `logs/`, and blocks `.example` files)
- Write access for the web server in the project directory (for `cache/`, `logs/` and `config/users.json`)
- On hosts running PHP-FPM, the `php_flag` lines in `.htaccess` have no effect: turn off `display_errors` in the hosting control panel

## Configuration

Both files are gitignored and are **not** deployed automatically. Upload them once by hand via FTP. `config/users.json` is created by the portal itself; it is also gitignored and excluded from deployment, so pushes never overwrite it.

1. **`config/env.php`** – copy from `config/env.php.example`:
   - `GITHUB_OWNER`, `GITHUB_REPO`: the repository whose releases are shown
   - `GITHUB_TOKEN`: personal access token with read access to the repository's contents (required for a private repository; a fine-grained token with "Contents: read-only" is enough)

2. **`config/users.php`** – copy from `config/users.php.example` and add users. Generate a hash with:

   ```bash
   php scripts/create-user.php "MyPassword"
   ```

   The password must be at least 8 characters long. Give at least one user `'admin' => true`; everyone else can then be invited through the portal instead of editing this file.

## Running locally

```bash
cp config/env.php.example config/env.php
cp config/users.php.example config/users.php
php -S localhost:8000 scripts/router.php
```

Then open `http://localhost:8000`. The PHP built-in server ignores `.htaccess`; `scripts/router.php` mirrors its clean-URL and 404 rules.

## Building the CSS

Tailwind classes are compiled into `assets/tailwind.css`, which is committed so deployment needs no build step. After changing classes in the PHP files, rebuild it:

```bash
npx tailwindcss@3.4.17 -i assets/tailwind.input.css -o assets/tailwind.css --minify
```

## Updating the icon font

`assets/fonts/material-symbols-outlined.woff2` contains only these icons; any other name shows up as plain text:

`android, arrow_back, check_circle, content_copy, delete, download, error, group, history, install_mobile, inventory_2, link, lock, logout, mail, person, person_add, schedule, settings, smartphone, tablet_android, verified, wifi`

To add one, extend the list and open this URL with all names, comma-separated without spaces and in alphabetical order (otherwise Google Fonts rejects the request):

```
https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&icon_names=android,arrow_back,…
```

Download the WOFF2 file named in the returned CSS, replace the font file with it and raise `?v=` in `assets/icons.css`.

## Deployment

Every push to `main` uploads the project via FTP using GitHub Actions (`.github/workflows/deploy.yml`). Excluded are `.git/`, `.github/`, `config/`, `cache/`, `logs/`, `scripts/`, `site/`, log files, `.DS_Store`, the Tailwind build input and this README.

Required repository secrets:

| Secret | Meaning |
|---|---|
| `FTP_HOST` | FTP server |
| `FTP_USER` | FTP user |
| `FTP_PASSWORD` | FTP password |
| `FTP_SERVER_DIR` | Target directory of the portal on the server (with trailing `/`) |
| `SITE_FTP_SERVER_DIR` | Target directory of makumo.de (with trailing `/`), see [Website makumo.de](#website-makumode) |
| `SITE_SMTP_USER`, `SITE_SMTP_PASSWORD` | Login of the mailbox `formular@makumo.de`, which sends the messages of the contact form |

## Website makumo.de

`site/` holds the static website of the umbrella brand makumo: plain HTML, one stylesheet, a few lines of JavaScript, no build step. Only the contact form uses PHP. It lives in its own folder because the repository root is the web root of the portal, where an `index.html` could take precedence over `index.php`.

- The **contents of `site/`** must become the web root of makumo.de; links are root-relative (`/railflow/`, `/assets/…`).
- Deployment: every push to `main` that changes `site/` uploads it via FTPS (`.github/workflows/deploy-site.yml`), with the FTP account of the portal and the target directory from `SITE_FTP_SERVER_DIR`. Without that secret nothing is uploaded. Afterwards the workflow checks the main page, the contact form and the HTTPS redirect at `SITE_URL`. That is `https://test.makumo.de` until the launch; then set it to `https://www.makumo.de` and point makumo.de to the same folder with PHP 8. `site/.htaccess` redirects makumo.de to `https://www.makumo.de/`. Started by hand, it only lists the changes unless "dry-run" is unticked.
- Pages: `/` (main page with both product cards), `/railflow/` and `/hems/` (product pages), `/kontakt/` (contact form), `/impressum/` and `/datenschutz/` (legal pages).
- Header and footer are repeated in each page; change them in all six files.
- The contact form (`site/kontakt/index.php`) needs PHP 8 on makumo.de and sends to `CONTACT_ADDRESS` over SMTP (`smtp.php`), logged in to the mailbox `SENDER_ADDRESS`; the visitor's address goes into Reply-To. PHP's `mail()` does not work here: the host accepted the messages but never delivered them. The workflow writes the login from the secrets to `site/kontakt/smtp-config.php`, which is not in the repository and not served. It stores nothing and sets no cookies. To test it locally, let that file return `['server' => 'tcp://localhost:2525', 'user' => 'x', 'password' => 'x']` and run a test mail server there.
- The YouTube player loads only after a click (`site/assets/js/main.js`). Set the 11-character video ID in `data-youtube-id` and optionally a playlist in `data-youtube-playlist`; with an invalid ID the page shows a message and does not contact YouTube.
- Logo and type follow the portal and the apps: kangaroo (`logo.svg`, a copy of `assets/logo.svg`) with "makumo" in Outfit Light, headlines light, nothing heavier than 500. The fonts in `site/assets/fonts/` are copies of `assets/fonts/outfit-*.ttf` with their licence. The kangaroo appears once per page, in the header; the product pages show their name as text below it. On the RailFlow page it is orange (`logo-railflow.svg`, `logo.svg` with the colours of the app's emblem).
- `.htaccess` makes browsers check HTML, CSS and JS for changes on every visit, so a new page is never shown with an old stylesheet.
- The app screenshots (`site/assets/img/railflow-*-{640,1200,1920}.webp`) are made from 1920×1200 captures (phone 900×2000) with `cwebp -q 82 -sharp_yuv -metadata none`, plus a version 1200 px wide (`-resize 1200 0`; phone 640 px only).
- The RailFlow page and card use the app's HUD dark theme. The colours in `.theme-railflow` (`site/assets/css/style.css`) are copied from `HUD_DARK` in the app repository (`Themes.kt`); update them when the app theme changes. The page background is the mesh of the HEMS page with its own glow colours (`--glow-1` to `--glow-5`).
- The HEMS page uses the design of the portal. The tokens in `body.theme-hems` are copied from the portal's `tailwind.config.js` (colours) and `assets/style.css` (mesh background); update them when the portal design changes. They apply to the page only, the HEMS card on the main page keeps its neutral look.

Preview locally:

```bash
php -S localhost:8001 -t site
```

## Known limitations

- The login lock is per IP address. Users behind the same IP (e.g. an office network) share one counter.
- Download counts: the higher of GitHub's counter and the number of entries in `logs/downloads.log` per tag and file (GitHub does not reliably count downloads through the signed API URL). GitHub's part can be up to 5 minutes old because of the cache. Downloads before the log existed are not counted locally.
