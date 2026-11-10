# Student Support & Grievance Portal

A web portal for the Software Engineering Department at Superior University, Lahore, that digitizes the paper-based student application/grievance process. Students submit and track applications online; an Admin Officer reviews, prioritizes, communicates, and updates status; a Super Admin manages departments, accounts, categories and system settings.

Built with Laravel 13, MySQL 8.4, Blade + Livewire + Alpine.js + Tailwind CSS (Vite).

## Requirements

- PHP 8.4
- MySQL 8.4
- Node.js (for the Vite asset build)
- [Laravel Herd](https://herd.laravel.com/) (recommended for local development) or any environment that can serve a Laravel app and run `php artisan serve`

## Local setup

1. **Clone and install dependencies**

   ```bash
   composer install
   npm install
   ```

2. **Environment file**

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Open `.env` and fill in:
   - `APP_URL` — e.g. `http://student-support-portal.test` if served by Herd.
   - `DB_*` — your local MySQL connection (see [Database](#database) below).
   - `MAIL_*` — a Mailtrap inbox for local development (see [Mail](#mail) below).
   - `STUDENT_EMAIL_DOMAIN` / `STUDENT_REGISTRATION_NO_PATTERN` — only if your institution's format differs from the defaults already filled in.

3. **Database**

   Create a MySQL 8.4 database and user matching your `.env` (locally this is typically `student_support_portal` / `portal_user`), then run:

   ```bash
   php artisan migrate
   ```

4. **Seed the required accounts**

   ```bash
   php artisan db:seed
   ```

   This creates the Software Engineering department, the three roles, the default application categories, default settings, one Super Admin and one Admin Officer (credentials from `SEED_SUPER_ADMIN_*` / `SEED_ADMIN_OFFICER_*` in `.env`, defaulting to `superadmin@superior.edu.pk` / `admin.se@superior.edu.pk`, both with password `Password123!`).

   `AdminUserSeeder` refuses to run with these default passwords when `APP_ENV=production` — set real `SEED_*` values before seeding a production database.

5. **Seed demo data (optional, for UI testing)**

   ```bash
   php artisan db:seed --class=DemoSeeder
   ```

   Creates 10 realistic demo students (Pakistani names, English content) with 23 applications across every status, a few message threads (free-text messages, info/document requests, and student responses), and three announcements (one live, one scheduled, one expired). This is **not** run by the default `db:seed` — run it explicitly, and only once per database.

   If you need to change the demo dataset's content later (e.g. after a supervisor review) without creating duplicate rows, edit `database/seeders/DemoSeeder::demoStudents()` and run:

   ```bash
   php artisan demo:refresh
   ```

   This rewrites the existing demo students/applications in place. It never touches `su92-bssem-f22-171@superior.edu.pk` or the seeded Super Admin / Admin Officer accounts, so it's safe to run against a database that also has real-looking manual test data under that protected account.

6. **Build frontend assets**

   ```bash
   npm run build
   ```

   Or `npm run dev` for a watching dev server (see [Running the app](#running-the-app) below for the all-in-one option).

## Running the app

With Laravel Herd, the site is already served — just visit the `APP_URL` from your `.env`.

Without Herd, or to also run the queue worker and Vite dev server together:

```bash
composer run dev
```

This runs three processes concurrently:

- `php artisan serve` — the HTTP server
- `php artisan queue:listen --tries=1 --timeout=0` — the queue worker, since application submissions, status changes, messages, and announcements all send **queued** database notifications and emails
- `npm run dev` — the Vite dev server for hot-reloading assets

If you run these processes separately instead (e.g. in production), make sure a queue worker is always running — nothing will be emailed or appear as a database notification without one.

### Scheduler

This application registers 7 scheduled tasks in `routes/console.php` (Gmail reply sync, insights rebuild, and monitoring jobs) — `php artisan schedule:list` shows them. In production a single cron entry must run Laravel's scheduler every minute; a ready file is in `deploy/student-support-portal.cron` (install into `/etc/cron.d/`). The equivalent crontab line is:

```cron
* * * * * cd /path-to-project && php artisan schedule:run >> /dev/null 2>&1
```

## Mail

### Development (Mailtrap)

1. Create a free inbox at [mailtrap.io](https://mailtrap.io).
2. Open its SMTP settings and copy the host, port, username and password into `.env`'s `MAIL_*` variables (see `.env.example`).
3. Every email the app sends (verification, password reset, application notifications, etc.) lands in that inbox — nothing is ever sent to a real address.

### Production (Gmail / Google Workspace)

The spec calls for Gmail SMTP via a Google Workspace App Password, sending as `zeeshan.ahmed@superior.edu.pk` with the from-name "SE Department - Student Support":

1. In the Google Workspace admin for that account, enable 2-Step Verification.
2. Generate an **App Password** (Google Account → Security → App passwords) — never use the account's real login password here.
3. Set in the production `.env`:

   ```env
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=587
   MAIL_SCHEME=tls
   MAIL_USERNAME=zeeshan.ahmed@superior.edu.pk
   MAIL_PASSWORD=the-16-character-app-password
   MAIL_FROM_ADDRESS="zeeshan.ahmed@superior.edu.pk"
   MAIL_FROM_NAME="SE Department - Student Support"
   ```

All mail settings come from `.env` — credentials are never hardcoded in the codebase.

### MAIL_ALWAYS_TO — non-production safety net

Any environment that is **not** `production` (local, staging, a demo server) but is pointed at a real SMTP provider risks emailing real students or staff by mistake. Setting `MAIL_ALWAYS_TO` in `.env` redirects **every** outgoing email to that one address instead, regardless of its real recipient:

```env
MAIL_ALWAYS_TO=your-catch-all-inbox@example.com
```

This has no effect when `APP_ENV=production` — leave it blank there. See `App\Providers\AppServiceProvider::configureMailSafety()`. It also applies to forward emails sent through the Gmail API (see below).

## Google sign-in and Connected Gmail (staff)

Staff (Admin Officer, HOD, Dean, Super Admin) can sign in with Google, and each staff member connects their own Gmail once so that forwards are emailed **from their own account**. The portal only asks for the `gmail.send` scope (it can send, never read), never stores a Google password, and keeps the OAuth tokens encrypted. Disconnecting revokes the access at Google and deletes the tokens.

### Google Cloud setup

1. In [Google Cloud Console](https://console.cloud.google.com/), create a project and enable the **Gmail API**.
2. Configure the OAuth consent screen (Internal for a Google Workspace domain) with the scopes `openid`, `email`, `profile` and `https://www.googleapis.com/auth/gmail.send`.
3. Create an OAuth client ID of type **Web application** and add the redirect URI, e.g. `https://portal.example.edu.pk/auth/google/callback`.
4. Set in `.env`:

   ```env
   GOOGLE_CLIENT_ID=...
   GOOGLE_CLIENT_SECRET=...
   GOOGLE_REDIRECT_URI=https://portal.example.edu.pk/auth/google/callback
   ```

### Settings

| Variable | Default | Meaning |
|---|---|---|
| `STAFF_GOOGLE_DOMAINS` | `superior.edu.pk` | Comma-separated domains whose Google accounts may sign in as staff. Google sign-in never creates users: the account must match an active staff user by portal email or by connected Google email. Students always use their password login. |
| `STAFF_PASSWORD_LOGIN` | `true` locally, `false` in production | When `false`, Admin Officers, HODs and Deans can only sign in with Google. The Super Admin always keeps password login as a fallback. |
| `GOOGLE_ALLOW_EMAIL_MISMATCH` | `false` | Local testing only: allows connecting a Google account whose address differs from the portal email (e.g. a personal Gmail). Ignored in production. |

### Local testing

Google does not accept `.test` redirect URIs, so test OAuth on `http://localhost:8000`:

```env
APP_URL=http://localhost:8000
GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
GOOGLE_ALLOW_EMAIL_MISMATCH=true   # only if you use personal Gmail accounts
MAIL_ALWAYS_TO=your-inbox@example.com
```

Then run `php artisan serve` and a queue worker (`php artisan queue:listen`), or simply `composer run dev`.

### Forward emails

Every forward (Admin Officer → HOD/Dean, HOD → Dean/Registrar, Dean → Registrar) is emailed from the forwarder's connected Gmail, as well as the in-portal notification. A staff member without a connected Gmail cannot forward. The email includes the application, student details, the earlier forward/remark chain and the attachments (up to 15 MB in total; larger files are listed by name with a link to the portal). Each forward shows its email status (pending, sent, failed); the forwarder can send a pending email or retry a failed one from the forward chain. If Google revokes the access, the staff member sees a "Reconnect your Gmail" banner.

## File uploads

Application attachments accept PDF, JPG, JPEG, PNG, DOC and DOCX files up to 5 MB each (max 3 per upload). The production server's `php.ini` must allow at least that:

```ini
upload_max_filesize = 10M
post_max_size = 32M
```

This matches the local Herd `php.ini` the application was built against. Files are stored on a private disk under a randomly generated filename (the original filename is kept only in the database) and served only through an authorized controller — never from a publicly accessible URL.

## Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_KEY`
- [ ] Real `SEED_SUPER_ADMIN_*` / `SEED_ADMIN_OFFICER_*` credentials before running `php artisan db:seed` (the default password is refused in production)
- [ ] `MAIL_ALWAYS_TO` left **blank**
- [ ] Gmail/Google Workspace SMTP configured with a real App Password (see [Mail](#mail))
- [ ] Google OAuth client configured with the production redirect URI, `GOOGLE_ALLOW_EMAIL_MISMATCH=false` (see [Google sign-in](#google-sign-in-and-connected-gmail-staff))
- [ ] `upload_max_filesize` / `post_max_size` raised per [File uploads](#file-uploads)
- [ ] A persistent queue worker running (e.g. `php artisan queue:work` under Supervisor, see `deploy/student-support-portal-worker.conf`) — `queue:listen` is for local development only
- [ ] Scheduler cron installed (`deploy/student-support-portal.cron`); deploys run via Deployer (see [Deployment](#deployment))
- [ ] `php artisan migrate --force` run against the production database
- [ ] HTTPS enforced at the web server / load balancer
- [ ] **Required:** `BACKUP_ARCHIVE_PASSWORD` (16+ characters) set in `shared/.env`, and that password plus a copy of the production `.env` stored **outside the server** (password manager). Backups are encrypted with it; if the server is lost they cannot be decrypted without it
- [ ] Restore tested once from `backups/` (see [Deployment](#deployment))

## Deployment

Zero-downtime deploys use [Deployer](https://deployer.org) (`deploy/deploy.php`) to a DigitalOcean Ubuntu droplet. Layout under `/var/www/student-support-portal`: `releases/` (last 5 kept), `shared/` (`.env` and `storage/`), `backups/` (encrypted database and uploaded-file backups) and a `current` symlink.

One-time server setup:

- Create `/var/www/student-support-portal`, owned by the deploy user, which must be in the `www-data` group and have SSH access plus Git access to the repository, with PHP, Composer, Node/npm and `mysqldump` installed.
- Put the production `.env` at `shared/.env`.
- Nginx: `root /var/www/student-support-portal/current/public;` and use `$realpath_root` in `fastcgi_param SCRIPT_FILENAME` and `DOCUMENT_ROOT` so PHP-FPM follows the symlink.
- Install `deploy/student-support-portal.cron` and `deploy/student-support-portal-worker.conf` (both point at `current`).
- Optional: set `DEPLOY_PHP_FPM_SERVICE=php8.4-fpm` and allow the deploy user passwordless `sudo systemctl reload php8.4-fpm`.

Deploy (from your machine, after `composer install`):

```bash
export DEPLOY_HOST=your.server.ip DEPLOY_USER=deploy
vendor/bin/dep deploy -f deploy/deploy.php
```

Steps: new release, shared `.env`/`storage`, `composer install --no-dev`, `npm ci` and `npm run build`, **encrypted backup of the database and of every upload disk** (private attachments and public files such as profile photos, all under `storage/app`), `migrate --force`, `optimize`, switch the `current` symlink, `queue:restart`. Any failing step stops the deploy and the live site keeps running the previous release. Optional variables: `DEPLOY_BRANCH` (default `main`), `DEPLOY_REPOSITORY`.

Rollback to the previous release (one command):

```bash
vendor/bin/dep rollback -f deploy/deploy.php
```

Rollback switches the symlink back and restarts the queue; it does **not** undo migrations. If a migration must be reverted, restore the latest backup from `backups/` by hand:

```bash
read -rs BACKUP_ARCHIVE_PASSWORD && export BACKUP_ARCHIVE_PASSWORD
openssl enc -d -aes-256-cbc -pbkdf2 -pass env:BACKUP_ARCHIVE_PASSWORD -in db-<time>.sql.gz.enc | gunzip | mysql ...
openssl enc -d -aes-256-cbc -pbkdf2 -pass env:BACKUP_ARCHIVE_PASSWORD -in files-<time>.tar.gz.enc | tar -xz -C shared/storage/app
```

## Testing

```bash
composer ci:check
```

Runs Pint (code style), PHPStan/Larastan (static analysis), and the full Pest test suite, in that order. Run just the tests with:

```bash
php artisan test --compact
```
