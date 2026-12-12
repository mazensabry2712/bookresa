# BookResa — Deployment

## Latest verified Hostinger release — 2026-12-12

- Checkout root: `~/domains/bookresa.com/public_html`.
- Deployed branch/commit: clean `main` at `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`, matching `origin/main`.
- PHP CLI: `/opt/alt/php84/usr/bin/php` (PHP 8.4.28); database: MariaDB 12.3.4.
- Nine pending migrations completed successfully; migration-history rows increased from 92 to 101. See DOC/33 for the exact list.
- Laravel optimize clear, config cache and view cache completed. Maintenance mode was disabled and a queue restart signal was issued.
- Homepage smoke check: `https://bookresa.com/` returned HTTP 200.
- Pre-deploy database backup: `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz`, 65 KB, gzip test passed, SHA-256 `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`.

This confirms the release steps above only. It does not prove queue/scheduler cadence, restore capability, authenticated end-to-end workflows or payment-provider acceptance. The Hostinger runtime/profile below remains subject to SSH re-verification for each future deployment.



## Local development

Primary local environment:
- Windows + Laravel Herd
- PHP 8.4
- MySQL
- optional Redis
- Blade + Tailwind/Vite build

No Docker or WSL requirement for the standard local workflow. Recommended Herd domain: bookresa.test.

## Configuration

Configure APP, DB, session/cache/queue, mail, filesystem, locale/timezone, public URL and payment integration values in the target environment. Never commit .env or real provider credentials. Protect APP_KEY; it is required to decrypt encrypted platform payment settings.

The platform Kashier settings, when saved, are encrypted in the database. Environment values are only the fallback before a database-backed integration record exists. Do not expose or log secrets.

## Production topology

Internet → HTTPS web server → PHP 8.4/Laravel → MySQL + cache/queue + persistent storage → external mail/payment providers.

Use a supported PHP 8.4 CLI and web runtime. Do not assume the default php command on a shared host points to the correct version; verify the binary and version explicitly before Composer or Artisan operations.

Production should have HTTPS, secure cookies, OPcache, optimized Composer autoloading, supervised queue workers, a running scheduler, retained logs and tested backups. Redis is recommended for shared cache/locks/queue where the host supports it; do not claim Redis is active merely because the application is Redis-ready.

## Current Hostinger profile

The last verified BookResa shared-host profile (checked 2026-11-30) is:

- Application checkout/document root: `~/domains/bookresa.com/public_html`.
- PHP 8.4 CLI: `/opt/alt/php84/usr/bin/php`. Verify it with `/opt/alt/php84/usr/bin/php -v` before Artisan or Composer operations.
- Node.js/npm are not available in the Hostinger shell. Build Vite assets in CI or another controlled release environment, then deploy the generated `public/build` output. Do not run `npm ci` or `npm run build` on this host.
- Preserve host-managed `.htaccess`, uploads, and any untracked production files discovered during preflight. Never use blanket cleanup or `rsync --delete` until every affected path has been reviewed and backed up.
- Do not run production seeders. Seed data belongs to local development or an explicitly approved non-production environment.

These details are an operational baseline, not proof that the live host still has the same checkout or runtime. Re-verify them over SSH for every release.

## Pre-deployment safety gate

Before touching production:

1. Identify the exact domain, document root, release checkout and current deployed Git SHA.
2. Verify the PHP CLI and web runtime versions, required PHP extensions, Composer compatibility and Node build requirements (build assets before release if Node is not available on the host).
3. Check git status, inspect the release diff and read every pending migration.
4. Confirm the current database backup completed, has a non-zero size, and can be read. Keep application files, uploads and any non-repository data in the backup plan.
5. Verify persistent storage paths, APP_KEY, database credentials, payment settings, webhook URL, queue driver, scheduler and mail transport without printing secrets.
6. Decide the rollback path before running migrations. Database rollback is not always safe after new writes.
7. Do not run seeders on production unless a specific reviewed production seeder is required.

A green CI run is necessary but does not replace this gate.

## Deployment sequence

Use the deployment process approved for the target host. A typical release sequence is:

    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
    npm ci
    npm run build

    # Only after backup, schema review and approval:
    php artisan migrate --force

    php artisan storage:link
    php artisan optimize:clear
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    php artisan optimize

Use the verified PHP 8.4 executable explicitly when the host has multiple PHP versions. If Node is unavailable on the host, build in the release environment and deploy the generated assets without overwriting host-specific files such as .htaccess.

Do not run migrations automatically as part of an unreviewed deployment. Confirm the release's migrations and compatibility with the currently deployed application first.

## Queue

Run workers continuously under a supervisor/process manager:

    php artisan queue:work --sleep=1 --tries=3 --timeout=120

Restart workers after deployments. Select the queue connection according to the verified production environment; do not hardcode Redis if the deployed environment uses another supported driver.

## Scheduler

Run Laravel Scheduler every minute using the host scheduler:

    php artisan schedule:run

Verify that scheduled tasks actually execute by inspecting timestamps and logs. The application includes hourly booking-payment expiry/reconciliation scheduling; a schedule entry alone is not proof that the command runs successfully.

## Storage and backups

Use Laravel Filesystem with persistent storage. Use S3-compatible/object storage when the deployment scale or host requires it.

Back up:
- database (including routines/triggers/events when used);
- uploaded files and other persistent storage;
- required application-specific files outside Git;
- deployment configuration and encrypted settings recovery material, without exposing secrets.

Keep backups off-server where possible, enforce retention and periodically restore into a separate staging database. A backup is not verified until an actual restore and application smoke test succeeds.

## Deployment verification

- Confirm deployed SHA and clean release status.
- Confirm homepage, login, workspace selection and tenant isolation.
- Verify representative public booking, staff schedule, email and notifications.
- Confirm queue workers and scheduler are processing jobs.
- Inspect Laravel/web/PHP logs and failed jobs.
- Verify payment return/webhook delivery with a sandbox payment before live charges.
- Check storage permissions, HTTPS/security headers, cache/OPcache and backup jobs.
- Verify migrations and critical table/index presence.

## Scaling

Start with one application and MySQL. Add Redis/queue capacity/object storage based on measured bottlenecks. Consider Octane/FrankenPHP only after benchmarking.

## Workflow policy

Project maintenance changes are made directly on main; do not create feature branches or Pull Requests for this workflow. Preserve history and avoid force pushes.
