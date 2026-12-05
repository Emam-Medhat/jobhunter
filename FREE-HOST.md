# Putting Global Job Hunter on a free shared host (no SSH, no Composer)

For hosts with a file manager or FTP, a MySQL database, PHP, and cron. Written for Apache hosts (InfinityFree, 000webhost-style, cPanel free tiers). Nothing here signs up anywhere for you.
General server notes are in `DEPLOY.md`. This file is the short path for a host with no command line.

## Before you start: is the host good enough?

Check all four. If one is missing, pick another host.
1. **PHP 8.2 or newer** (the host panel has a PHP version switch).
2. **MySQL 8.0 or newer, or MariaDB 10.6 or newer.** Free hosts usually give MariaDB, which is fine: the app runs on MariaDB 10.6.20 with the same full test suite as on MySQL 8.0.40 (InfinityFree's MariaDB included). Set `DB_CONNECTION=mariadb` on MariaDB and `mysql` on MySQL. SQLite will not work. If the host's MariaDB is older than 10.6, the setup step fails at the first migration with a SQL error; that is the honest signal that the host is too old.
3. **Cron** that can run a PHP script every minute. Without it there is no background work (see section 5).
4. **`.htaccess` is honoured** (Apache). On nginx-only hosts the root `.htaccess` does nothing and you must point the document root at `public/`.

## 1. Upload

Upload `globaljobhunter-upload.zip` to the host's web root (`htdocs` or `public_html`) and extract it there, so that `artisan`, `app`, `vendor` and `public` all sit in the web root. The zip contains no `.env`.

## 2. Create `.env`

In the file manager, copy `.env.production.example` to `.env` and fill:
`APP_URL` (exact public URL, https if the host has it), the `DB_*` values from the host's MySQL panel, `MAIL_*` (or leave `MAIL_MAILER=log`, then no email is ever sent), `SESSION_SECURE_COOKIE=true` only if the site is on https, and:

```
SETUP_TOKEN=<a long random string, 40 or more characters, letters and digits>
SUPER_ADMIN_EMAIL=<your email>
SUPER_ADMIN_PASSWORD=<a strong password>
APP_KEY=                      # leave empty, the setup step creates it
```

Do not put the real values anywhere except this `.env` on the host. If the host forbids symlinks, also add `PUBLIC_UPLOADS_PATH=public/uploads` (see section 6).

## 2b. Load your data (optional, before step 3)

The setup step creates an empty site. To start with your jobs, companies, sources and taxonomies:

1. Make a data-only dump in dependency order (the exact `mysqldump` line is in DEPLOY.md 1a) and split it: `python3 scripts/split-data-dump.py data.sql out/ --max-mb 8 --reset-file reset.sql`. Never cut a file by hand: the splitter only cuts between statements, and it starts each file with a `--` comment because some host importers refuse `/* */` blocks. `out/MANIFEST.txt` gives the order and the row count per table.
2. Either upload the numbered files (`data-001.sql`, `data-002.sql`, ...) into `storage/app/data/` on the host and press setup once (recommended: it does migrate, import and seed in the right order), or import them one by one in phpMyAdmin in the order in the manifest. That folder is not reachable from the web.
3. If you used phpMyAdmin: after the last file, delete `storage/framework/setup.lock` and press **Run setup once** again. It finds no data files, so your data stays untouched, and it runs the seeder, which restores roles and makes your account an administrator. Without that step you can sign in but you are not an admin: the import replaces the roles table.

Foreign key checks stay **on**: the files are in dependency order (sources, companies, company_career_pages, jobs, then the tables that reference them). If a file fails with a foreign key error, it means an earlier file was skipped, so import them in order.

Passwords: the dump carries no users at all. If you ever dump a database that has users, the setup import replaces every imported password with a random one and re-creates the super admin from `SUPER_ADMIN_*`, so no test account can sign in on a public URL.

## 3. Run the one-time setup over HTTP## 3. Run the one-time setup over HTTP

Open `https://YOUR-SITE/_setup/<SETUP_TOKEN>` and press **Run setup once**. It does, in order: create the app key (saved into `.env`, never shown), `migrate --force`, the data import if `storage/app/data/` holds any `.sql` files (see 2b), `db:seed --force` (roles and the first admin from `.env`), `storage:link`, and `config:cache`, `view:cache`, `event:cache`. It stops at the first failed step and shows which. Once it succeeds it writes a lock file, and every later visit gets 410. It is not behind login because no user exists yet; the token is the lock (24 characters minimum, compared in constant time; there is no rate limit because the rate limiter needs the database tables that do not exist yet, so use a long random token).

**Remove it afterwards (do all four):**
1. Delete `SETUP_TOKEN`, `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` from `.env`.
2. Delete `routes/setup.php`.
3. Delete `app/Http/Controllers/SetupController.php`.
4. Delete `storage/framework/setup.lock` if you want to be able to run it again on a fresh database (leave it otherwise).

Removing the token alone already switches it off (the route only exists while the token is set, and cached config does not load `.env`). Steps 2 and 3 remove the code.

Then sign in at `/login` with the admin email and change the password. Every job source is disabled until an admin enables one. Read each source's terms first.

## 4. Web root without `public/`

The zip has a `.htaccess` at the top. It sends every request into `public/` and refuses dotfiles, so `.env`, `vendor`, `app` and `storage` cannot be fetched by URL. Check it after install: `https://YOUR-SITE/.env`, `/vendor/autoload.php`, `/artisan`, and `/storage/logs/laravel.log` must all return 403 or 404, and `/` must show the site. (This could not be tested here because there is no Apache in the build environment. It is the standard rewrite, but check it.) If the host lets you choose the document root, set it to `public/` instead and ignore the root `.htaccess`.

## 5. Cron (the only "background process" a free host gives)

Add two cron jobs in the host panel (adjust the PHP path and folder; the panel usually shows them):

```
* * * * * /usr/bin/php /home/USER/htdocs/artisan schedule:run >/dev/null 2>&1
* * * * * /usr/bin/php /home/USER/htdocs/artisan queue:work --stop-when-empty --tries=3 --max-time=50 >/dev/null 2>&1
```

The first runs the scheduler (daily digests, reminders, job expiry; the source dispatcher does nothing while sources are disabled). The second works through the queue and exits when it is empty. Delay is up to a minute. If the host's minimum cron interval is 5 or 15 minutes, CV parsing and every notification are delayed by that much. If the host has no cron at all, nothing queued ever runs.

## 6. What breaks on a free host, and what the user sees

Each of these was checked in code and, where noted, run.

| Missing on the host | What happens | What the user sees |
|---|---|---|
| `pdftotext` (poppler) | PDF text cannot be read. Run here with the binary missing. DOCX CVs still work (they use PHP's zip). | The CV is saved, marked as failed with "The PDF could not be read." No crash. |
| `ffprobe` | Video uploads are refused. Run here with the binary missing. Images still work. | "Video uploads are unavailable right now because the video checker is not installed." |
| `proc_open` disabled (common) | Same two paths: PDF and video fail closed with the same messages. | Same as above. |
| `symlink()` disabled | `storage:link` fails and the setup page says so. Logos, covers and avatars would 404. | Fix: set `PUBLIC_UPLOADS_PATH=public/uploads` in `.env` and run `config:cache` again (or re-run setup on a fresh `.env`). Files are then written under the web root. Existing files are not moved. |
| Queue worker not running (no cron) | CVs stay unparsed, analysis waits, no notification or email is sent. | The app shows a stalled notice instead of spinning forever. Nothing is lost, the work waits in the table. |
| Low PHP upload limits (`upload_max_filesize`, `post_max_size`, often 2 to 10 MB) | The app's own limits are higher (CV 5 MB, logo 2 MB, cover 4 MB). PHP rejects the file before the app sees it. | An upload error on the form, not a crash. NOT tested here: the exact message comes from the browser upload and was not checked. |
| Low memory or short execution time | Large uploads and CV analysis can be killed by the host. | A failed or stalled item. AI jobs retry up to 4 times with a pause between tries. NOT tested with real host limits. |
| Sleeping or throttled site (free hosts pause idle sites) | The first visit after a pause is slow. Cron may be skipped while paused. | A slow first load. Digests and reminders can arrive late. |

**What the app assumes about the host:** a writable `storage/` and `bootstrap/cache/` (sessions, cache and queue use the database, but logs, compiled views and uploaded files are on disk), a database that survives, and a clock set to UTC or the host's real time. It does not need a long-running process: the worker runs from cron, and the scheduler's 30-second source check only matters when a source is enabled.

Free hosts also often delete or suspend inactive accounts, cap inodes (the `vendor` folder has many files), and block outgoing HTTP (job sources would then fail; email over SMTP is often blocked on the free plan). None of that is under the app's control. Back up the database and `storage/app` yourself (`DEPLOY.md` section 8).

**Upgrading an existing install.** `robots.txt` is served by a route now, not by a file. If the host already has `public/robots.txt` from an earlier upload, delete it, or the old static file keeps answering instead of the route.
