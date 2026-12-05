# Install and first run

Global Job Hunter: Laravel 12, PHP 8.2+, MySQL 8 or MariaDB 10.6+, Blade + Livewire, Tailwind via Vite.

A fresh install has an **empty job catalogue on purpose**. There is no sample data and no fake listing anywhere: every job row comes from a real fetch of a public source that succeeded. This file gives the one path that loads real jobs without any API key.

## 1. Requirements

- PHP 8.2 or newer with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`
- Composer 2
- Node 20+ and npm
- MySQL 8.0+ or MariaDB 10.6+ (the schema uses InnoDB `FULLTEXT` indexes for job search; SQLite will not work). Set `DB_CONNECTION=mysql` or `mariadb` to match.

## 2. Install the code

```bash
composer install
cp .env.example .env
php artisan key:generate
```

## 3. Create the database

```sql
CREATE DATABASE jobhunter CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

In `.env`:

```
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=jobhunter
DB_USERNAME=your_mysql_user
DB_PASSWORD=your_mysql_password
```

Set the first super admin. It is created by the seeder from these values and nowhere else (nothing is hardcoded):

```
SUPER_ADMIN_EMAIL=you@example.com
SUPER_ADMIN_PASSWORD=a-strong-password
SUPER_ADMIN_NAME="Your Name"
```

## 4. Schema, catalogue rows, assets

```bash
php artisan migrate --seed
npm install
npm run build
```

`migrate --seed` creates the schema, the roles and permissions, the languages, the plan catalogue and the eight source rows. The sources arrive **disabled**: nothing is fetched and nothing is scheduled until you run an import or enable a source.

## 5. Load real jobs (one command, no keys needed)

```bash
php artisan jobs:first-import
```

What it does, in order:

1. Re-seeds the source rows and plan catalogue if they are missing.
2. Stores the user-approved company list (24 Greenhouse and Lever boards) without fetching anything.
3. Fetches Remote OK and Remotive once each.
4. Syncs the first 8 approved boards, 5 seconds apart, one request per board.
5. Prints one row per source and board: outcome, fetched, new, merged, updated, rejected, failed.
6. Marks a source `working` only where the fetch really wrote rows.

Then open `/jobs`. In the verified run on 3 December 2026 that default path wrote 639 jobs (Remote OK 100, Remotive 15, the eight boards 524 after duplicate merges); the number depends on what the boards have open that day.

Useful variations:

```bash
php artisan jobs:first-import --dry-run              # show the plan, call nothing
php artisan jobs:first-import --boards=24 --gap=5    # all 24 approved boards (about 2 minutes)
php artisan jobs:first-import --boards=0             # aggregators only (Remote OK + Remotive)
php artisan jobs:first-import --skip-aggregators     # boards only
```

Single steps, if you prefer them one at a time:

```bash
php artisan sources:run remoteok --force
php artisan sources:run remotive --force --limit=50
php artisan boards:import-approved                   # store the approved list, fetch nothing
php artisan boards:sync careem tamara bybit --gap=5  # approved slugs only, 429 stops the run
```

No queue worker is needed for any of these: ingestion runs inside the command, synchronously, and writes to the database before it returns.

## 6. Which sources need what

| Source | Key needed | Status on a fresh install | Notes |
|---|---|---|---|
| Remote OK | no | works with `jobs:first-import` | public JSON feed; 4 requests/day is our own conservative cap |
| Remotive | no | works with `jobs:first-import` | public API; about 4 calls/day advised by the provider; data delayed 24h |
| Greenhouse boards | no | works with `jobs:first-import` | per-company public board API; only approved boards are fetched |
| Lever boards | no | works with `jobs:first-import` | per-company public postings API; only approved boards are fetched |
| USAJOBS | yes: key + email | blocked until you add them | register at developer.usajobs.gov, then add under `/admin/credentials` (source `usajobs`) |
| Jooble | yes: key | blocked until you add it | register with Jooble, then add under `/admin/credentials` (source `jooble`) |
| Adzuna | provider approval | blocked | needs a developer agreement with Adzuna first |
| EURES | provider approval | blocked | needs an agreement with EURES first |

The 24 approved boards are listed in `docs/COMPANY_LIST.md` (Careem, Tamara, Bybit, Scale AI, Yassir, Soum, Strategic Gears and others).

## 7. Run the app

```bash
php artisan storage:link   # required once: profile photos and cover images are served from public/storage
php artisan serve          # http://localhost:8000
```

For anything beyond a local check, point the web server document root at `public/`.

## 8. Background pieces (needed for the full product, not for the import)

Imports, search, matching, saved searches and the API all work without these. CV analysis, AI tasks, notifications and scheduled discovery need them.

```bash
php artisan queue:work --tries=3        # run under supervisor in production
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

What that cron entry runs, all of it off by default or harmless when empty: source dispatch, expiry of stale jobs, the daily and weekly digests, saved-search alerts, company watch alerts, application follow-up reminders, and interview reminders (`notifications:send --kind=interviews`, hourly, for interviews in the next 24 hours).

Scheduled discovery stays off until you enable a source at `/admin/sources`. A source is only eligible once it has a verified real fetch, so run the import first.

## 9. If the import finds nothing

1. Run `php artisan jobs:first-import --dry-run` and confirm the aggregators and boards are listed.
2. Check outbound HTTPS from the server to `remoteok.com`, `remotive.com`, `boards-api.greenhouse.io` and `api.lever.co`.
3. Read the table the command prints. `rate_limited` means the provider asked us to wait and the retry time is stored; the run stops instead of retrying.
4. Check `/admin/source-health` for per-source outcomes and errors.
5. A single board that returns 404 usually means the company renamed its board slug; edit the row under `company_career_pages` or re-run `php artisan boards:import-approved`.

## 10. Tests

```bash
APP_ENV=testing php artisan test        # uses the jobhunter_test database; never touches jobhunter
```

The test database must exist and be separate:

```sql
CREATE DATABASE jobhunter_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
