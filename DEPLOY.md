# Deploying Global Job Hunter

One file for the day. Older upgrade notes and the migration table are in `docs/UPGRADE-AND-MIGRATIONS.md`.
Nothing here deploys anything for you. Each step is a command you run on your server.

**What was checked and what was not.** The production boot in section 2 was run for real on a scratch copy on MySQL 8.0.40 (production mode, debug off, `composer install --no-dev`, all caches, a fresh database, the migrations, the admin seeder, the scheduler list, a queue run, error pages, security headers, and a dump and restore), and again on MariaDB 10.6.20 through the HTTP installer (fresh database, migrate, seed, all caches, the home page, `/login`, `/up`, and a real FULLTEXT job search). A real HTTPS host, nginx, supervisor, shared-host cron, and real SMTP were NOT checked. Section 10 lists them.

## 0. What you need on the server

- PHP 8.2 or newer. The test run used 8.3 with mbstring, xml, curl, zip, pdo_mysql and fileinfo, which are the extensions this app uses directly (zip reads DOCX CVs). Composer will refuse to install if another required extension is missing.
- MySQL 8.0+ or MariaDB 10.6+. Both were run with the full suite and through this whole install (MySQL 8.0.40, MariaDB 10.6.20). Set `DB_CONNECTION=mysql` on MySQL and `DB_CONNECTION=mariadb` on MariaDB; every other `DB_*` value is the same. The schema needs InnoDB FULLTEXT indexes (job search) and `utf8mb4`. It uses no generated columns and no `utf8mb4_0900_*` collation, so a MariaDB host is fine. SQLite will not work.
- Composer 2, Node 20+ and npm (only to build the front end, see step 4).
- `pdftotext` (package `poppler-utils`). Without it, PDF CVs cannot be read.
- `ffprobe` (package `ffmpeg`). Without it, video uploads are refused (fails closed, no crash).
- A web server pointing at `public/` (nginx or Apache), with HTTPS.
- A way to run a background worker (section 4).

### MySQL or MariaDB: what differs

Both engines run this app. The differences found while getting MariaDB to pass the same suite:

- **Timestamp defaults.** MariaDB 10.6 ships with `explicit_defaults_for_timestamp=OFF`, and under that rule the `jobs.first_discovered_at` column (a `NOT NULL` timestamp with no default) is rejected with `SQLSTATE[HY000]: General error: 1067 Invalid default value`. MySQL 8 already has the setting on. `config/database.php` sends `SET SESSION explicit_defaults_for_timestamp=1` on every connection, so both engines behave the same without changing the schema. If a server refuses that statement, set `DB_TIMESTAMP_COMPAT=false` and turn the variable on globally instead.
- **Ties in top-N lists.** `MarketStats` orders the market overview by count only; when two countries had the same count, MySQL and MariaDB returned them in a different order. The queries now break ties by name, so both engines give the same list.
- **Everything else is the same.** FULLTEXT on InnoDB (the job search's `MATCH ... AGAINST`), `JSON` columns, `JSON_EXTRACT`/`JSON_UNQUOTE`, window functions, CTEs, `upsert`, `insertOrIgnore`, `lockForUpdate` and the `utf8mb4_unicode_ci` collation behave identically on 8.0.40 and 10.6.20. The full suite is green on both.
- **Search token length.** InnoDB's `innodb_ft_min_token_size` defaults to 3 on both engines, and `JobSearch` only uses `MATCH` for terms of 3 characters or more; shorter terms fall back to `LIKE`. Nothing to set.
- **Older than 10.6** was not tested. If a host gives MariaDB 10.3 or older, the first migration may fail and the honest answer is that the host is too old.

## 1. First install, in order

```bash
git clone <your repo> /var/www/globaljobhunter && cd /var/www/globaljobhunter   # or upload and unzip the bundle
cp .env.production.example .env
nano .env                                  # fill every line marked REQUIRED (section 2)
composer install --no-dev --optimize-autoloader
npm ci && npm run build                    # builds public/build. It is NOT in git, so the site has no CSS without this step.
php artisan key:generate --force           # once, ever. Keep the key in your backup.
php artisan migrate --force                # creates the 80 tables
php artisan data:import --force            # OPTIONAL: loads your jobs, companies, sources and taxonomies. Skip for an empty site. See section 1a.
php artisan db:seed --force                # creates roles, and the first super admin from SUPER_ADMIN_* in .env
php artisan storage:link                   # once per install. Logos, covers and post media 404 without it.
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```

After the seeder, delete `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` from `.env`, run `php artisan config:cache` again, then sign in and change the password. The seeded sources are all disabled. Nothing fetches jobs until an admin enables a source.

## 1a. Loading your data (jobs, companies, sources)

Schema first, data second. Two steps on purpose: if the import fails, you still have a schema to load into.

**Make the dump on the machine that has the data** (here, MySQL 8). Data only, no `CREATE TABLE`, so no
MySQL-8 collation (`utf8mb4_0900_ai_ci`) travels to a MariaDB that would reject it. Tables are listed in
dependency order, and `users` is left out on purpose (see the password note below):

```bash
mysqldump --single-transaction --quick --no-create-info --skip-triggers --skip-comments \
  --complete-insert --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 \
  --skip-add-locks --skip-disable-keys --skip-set-charset DB \
  sources companies company_career_pages jobs company_enrichment_reviews company_source_links \
  source_job_records duplicate_detection_logs source_health_metrics source_scan_logs \
  languages plans permissions roles role_has_permissions market_snapshots scheduled_task_runs > data.sql
```

The order matters: `sources` before `companies` before `company_career_pages` and `jobs`, and the tables
that reference jobs after it. With that order the import runs with foreign key checks **on**; nothing has to
be disabled.

**Split it** for a host whose importer caps file size:

```bash
python3 scripts/split-data-dump.py data.sql out/ --max-mb 8 --reset-file reset.sql
```

The splitter cuts only between statements, starts every file with a `--` comment line (some host importers
refuse `/* */` blocks), keeps each file under the limit, and writes `MANIFEST.txt` with the order and the
row count per table. `reset.sql` is a handful of `DELETE FROM` statements for the catalogue tables
(`role_has_permissions`, `permissions`, `roles`, `plans`, `languages`, `sources`): the migrations insert
their own rows there and this dump carries the full catalogue, so those rows go first. Without it the import
collides on duplicate ids.

**Load it:**

- With a command line: `php artisan data:import /path/to/data.sql` (or a directory of parts), then
  `php artisan db:seed --force`. Add `--force` in production.
- With no command line: put the file or all the numbered parts in `storage/app/data/`, then press **Run
  setup once**. The page says how many data files it found before you press it. It runs migrate, the
  import, then the seeder, in that order.
- Through phpMyAdmin, one file at a time in the order in `MANIFEST.txt`. Afterwards **delete
  `storage/framework/setup.lock` and press Run setup once again**: it finds no data files, so it does not
  touch your data, and it runs the seeder, which restores roles and re-attaches the `super_admin` role to
  the admin account. Skipping that leaves the admin able to sign in but not an administrator, because the
  import replaces the roles table.

Why the command-line path empties first: a few migrations insert their own catalogue rows and the dump
carries ids from the source machine. Appending collides. `INSERT IGNORE` is worse: it drops the colliding
rows without an error. That is how two sources vanished in testing. So the importer empties every table
except `migrations`, loads, and lets the seeder repair the catalogue.

**Passwords.** The dump carries no users, so nothing in it can sign in anywhere. If you dump a database
that does have users, the import replaces every imported password with a random one and re-creates the
super admin from `SUPER_ADMIN_*`, so no test account survives on a public site. Delete
`SUPER_ADMIN_PASSWORD` from `.env` once the import has run.

**Check it worked:** open `/jobs` and a company page. The counts on screen must match the manifest. If they
are zero, the import did not run.

## 2. The `.env` file

`.env.production.example` lists every key with a comment. The ones that break the site when wrong:

| Key | Must be | Why |
|---|---|---|
| `APP_ENV` | `production` | `local` changes error handling and enables dev behaviour |
| `APP_DEBUG` | `false` | `true` shows stack traces and configuration to visitors |
| `APP_KEY` | set by `key:generate` | losing or changing it logs everyone out and breaks encrypted values |
| `APP_URL` | the exact public `https://` URL, no trailing slash | logo, cover and file links are built from it. A wrong value gives broken images |
| `TRUSTED_PROXIES` | `*` or the proxy IPs when HTTPS ends at a load balancer, Cloudflare or another host | otherwise the app thinks it is on http: wrong links, no HSTS |
| `SESSION_SECURE_COOKIE` | `true` | cookies only over HTTPS |
| `DB_CONNECTION` | `mysql` on MySQL, `mariadb` on MariaDB | picks the connection. The rest of the `DB_*` values are identical on both |
| `DB_*` | a dedicated database user, not root | needs SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES |
| `DB_TIMESTAMP_COMPAT` | leave unset | see the engine notes below |
| `QUEUE_CONNECTION` | `database` | and a worker must run, section 4 |
| `MAIL_*` | real SMTP and a real `MAIL_FROM_ADDRESS` | with `MAIL_MAILER=log` no email is ever sent, silently |
| `FFPROBE_PATH` | output of `which ffprobe` | video uploads |

`FILESYSTEM_DISK` stays `local`. CVs are pinned to a private disk in code and are never web-reachable.

After any `.env` change run `php artisan config:cache`. With the config cached, edits to `.env` are ignored until you do.

## 3. Web server

Point the document root at `public/`, never at the project folder, so `.env`, `storage` and `vendor` are not served. Route everything that is not a file to `index.php` (the standard Laravel nginx or Apache rule). Redirect http to https at the server. Set `client_max_body_size 64M;` in nginx (or `LimitRequestBody` in Apache) and PHP `upload_max_filesize` and `post_max_size` to at least 64M, or video and image uploads fail before the app sees them.

## 4. Queue worker and scheduler (mandatory)

**What is queued:** CV parsing (`ProcessCv`), CV analysis (`AnalyzeCv`), CV optimising (`OptimizeCv`), match recompute (`RecomputeMatches`), AI tasks (`RunAiTask`), source backfill (admin button), and every notification: follow-up reminders, interview reminders, match digests, saved-search alerts, company watch alerts, connection and post activity, recommendations.

**If no worker runs:** uploaded CVs are never parsed, analysis and optimise stay waiting (the screen shows a stalled notice), match scores stop refreshing, and no notification or email is ever sent. The site looks up and nothing happens. This is the most common way this app fails on a new server.

**Scheduler (all hosts): one cron line.**

```
* * * * * cd /var/www/globaljobhunter && php artisan schedule:run >> /dev/null 2>&1
```

It runs: `sources:dispatch` (checks every 30 seconds; does nothing while all sources are disabled), `jobs:expire` at 03:30, and the notification digests and reminders between 07:30 and 08:20 plus hourly interview reminders. Check with `php artisan schedule:list`.

**Worker, route A: VPS with root (recommended).** Create `/etc/systemd/system/jobhunter-worker.service`:

```
[Unit]
Description=Global Job Hunter queue worker
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/globaljobhunter
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

Then `systemctl daemon-reload && systemctl enable --now jobhunter-worker`. Supervisor works the same way with the same command. `--max-time=3600` makes it restart hourly so it never runs stale code for long. After every deploy run `php artisan queue:restart`.

**Worker, route B: shared hosting (cPanel), cron only.** You cannot keep a process alive, so run the worker every minute and let it exit when the queue is empty:

```
* * * * * cd /home/USER/globaljobhunter && php artisan queue:work --stop-when-empty --tries=3 --max-time=55 >> /dev/null 2>&1
```

Delay is up to a minute. `queue:work --stop-when-empty` was run and exits cleanly. The cron timing and your host's process limits were not tested here.

Failed jobs land in the `failed_jobs` table and show on the admin queue page. `php artisan queue:retry all` retries them.

## 5. Storage: what lives where, and what a deploy must not delete

| Path (under `storage/app`) | What | Web reachable |
|---|---|---|
| `private/cvs/<user id>/` | uploaded CVs and generated DOCX | no |
| `public/companies/logos/<company id>/`, `public/companies/covers/<company id>/` | company logos and covers | yes, via `public/storage` |
| `public/avatars/<user id>/`, `public/covers/<user id>/` | candidate avatars and covers | yes |
| `public/posts/<user id>/` | post images and videos | yes |
| `livewire-tmp/` | temporary uploads | no, safe to empty |

It is all plain local disk. It survives a deploy only if the deploy does not replace `storage/`. If you deploy by unzipping over the folder, never delete `storage/app`. If you deploy with releases and symlinks (Deployer, Envoyer), make `storage` a shared symlink. Everything under `private/` and `public/` must be in your backups. If you ever move to several servers, uploads need a shared disk first, because local disk is per machine.

## 6. Permissions and ownership

The web server user (`www-data` on Debian and Ubuntu) must be able to write `storage/` and `bootstrap/cache/`, and nothing else.

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
chmod 600 .env
```

Run `artisan` commands as the same user (`sudo -u www-data php artisan ...`), otherwise cache and log files end up owned by root and the site fails with a permission error. The queue worker runs as the same user.

## 7. Security defaults in production

- Debug off: visitors see the plain error pages (404, 403, 419, 429, 500, 503), never a stack trace. Tested with debug off.
- `.env`, `storage`, `vendor` are not served as long as the document root is `public/`. Check by opening `https://your-host/.env`: it must return 404.
- Headers sent on every page: X-Frame-Options, X-Content-Type-Options, Referrer-Policy, a Content-Security-Policy, and HSTS once the request is seen as HTTPS (this needs `TRUSTED_PROXIES` behind a proxy).
- Cookies: HttpOnly, and Secure when `SESSION_SECURE_COOKIE=true`.
- Rate limits already in the app: login 5 per minute per email and address, registration 10 per hour per address, search 60, AI 10, applications 30, profile actions 20, the CV download 60, the public sitemap 60. Livewire file uploads use its default 60 per minute. There is no separate stricter upload limit.
- The fixture command `e2e:seed` refuses to run in production.
- Keep the server patched, open only 80 and 443 (and SSH), and never expose MySQL to the internet.

## 8. Backups and restore

**What to back up:** (1) the database, (2) `storage/app/private` and `storage/app/public`, (3) `.env` including `APP_KEY`. Code is in git and does not need a backup.

**Database, nightly:**
```bash
mysqldump --single-transaction --routines --triggers --no-tablespaces -u USER -p DATABASE | gzip > /backups/jobhunter-$(date +%F).sql.gz
```
**Files, nightly:** `tar czf /backups/storage-$(date +%F).tar.gz storage/app/private storage/app/public`. Copy both off the server (another machine or object storage). A backup on the same disk is not a backup. `scripts/backup.sh` in the repo is for the development sandbox only, do not use it on a server.

**Restore** (tested: a dump of the fresh install restored into an empty database gave the same 80 tables, user and 65 migration records):
```bash
mysql -u root -p -e "CREATE DATABASE jobhunter CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c jobhunter-DATE.sql.gz | mysql -u root -p jobhunter
tar xzf storage-DATE.tar.gz            # from the project folder
cp env-backup .env && php artisan config:cache && php artisan storage:link
```
Practise a restore once on a spare database before you need it.

## 9. Updating later (every deploy)

```bash
php artisan down --retry=60
git pull                                    # or unzip the new bundle without touching storage/ and .env
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force                 # migrations are additive; take a database dump first
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan queue:restart                   # workers reload the new code
php artisan up
```

Order matters: `composer install` before `migrate`, caches after `migrate`, `queue:restart` after the code is in place. If you skip `queue:restart`, workers keep running the old code. If you skip `config:cache` after an `.env` change, the change does nothing. To clear everything while debugging: `php artisan optimize:clear`.

If you copy the project from a development machine, delete `bootstrap/cache/*.php` first, then run `composer install --no-dev`. Stale cached provider lists from a dev install make the app crash with "class not found" on a production install (this happened in the test run).

## 10. Not verified, check on your server

1. HTTPS end to end, including `TRUSTED_PROXIES` with your real proxy, and that `https://your-host/.env` returns 404.
2. Real SMTP: send one test email (password reset) before trusting any digest.
3. The systemd or supervisor worker, or the shared-host cron, running for a day, with a CV uploaded and parsed.
4. `pdftotext` and `ffprobe` present (`which pdftotext ffprobe`), one PDF CV uploaded, one short video posted.
5. Upload size limits in nginx and PHP, with a 20 MB image and a 50 MB video.
6. A full backup and restore on your host.
7. The disk is large enough: videos are the big files.

## 11. Smoke test after deploy

Open `/up` (200), `/` and `/login`. Sign in as the admin. Open the admin health page: database and queue should read OK. Upload a CV and confirm it gets parsed within a minute. Open a nonsense URL and confirm you see the plain "Page not found" page. Open `/admin/sources` and confirm every source is disabled. Enable nothing until you have read each source's terms.
