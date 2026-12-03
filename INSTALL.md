# Global Job Hunter — setup

## Requirements
- PHP 8.2+ (ext-mysql, ext-mbstring, ext-xml, ext-curl, ext-zip, ext-intl)
- MySQL 8.0+
- Composer 2
- Node.js 20+ (asset build only)

## Install
1. `composer install`
   (generated folders are not in the archive: `mkdir -p storage/app/private storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache`)
2. `cp .env.example .env` and set at minimum:
   - `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT=3306`, `DB_DATABASE=jobhunter`, `DB_USERNAME`, `DB_PASSWORD`
   - `APP_URL`
3. `php artisan key:generate`
4. Create the database: `CREATE DATABASE jobhunter CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
5. Set `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` (and optionally `SUPER_ADMIN_NAME`) in `.env`, then:
   `php artisan migrate --seed`
   The seeder creates roles/permissions, languages, and the first super admin from those env vars only — no credentials are hardcoded anywhere.
6. `npm ci && npm run build`
7. `php artisan serve` (or point your web server at `public/`)

## Database
Schema only ships in this archive: `database/migrations` (all tables, including `credentials` — empty by design, API keys are entered at runtime in /admin/credentials) and `database/seeders`. No data dump, no real credentials.

## Tests
Create a second database `jobhunter_test`, then:
`APP_ENV=testing vendor/bin/pest`
Browser E2E: `cd e2e && npm ci`, then `SHOTS=/tmp ./scripts/e2e.sh` (runs against the testing DB only; it migrate:fresh's `jobhunter_test` — never point it at the real DB).

## Notes
- Personal read-only API: users create tokens at /settings/api (Laravel Sanctum); endpoints are GET /api/me, /api/applications, /api/saved-searches, /api/jobs/{id}.
- Scheduler entries live in `routes/console.php` — add `* * * * * php /path/to/artisan schedule:run` to cron on a server, plus a queue worker (`php artisan queue:work`).
- See STATUS.md, MASTER_ROADMAP.md and docs/ for phase history and the production-readiness split.
