# Deploying Global Job Hunter

Written for the case that matters: an install that already has real data on it, moving from the code it runs today to this HEAD. Every command below is meant to be run from the application root, as the same user the web server runs as.

Assumptions: PHP 8.2 or newer with the usual Laravel extensions, MySQL 8 or MariaDB 10.6+, Composer 2, Nginx or Apache pointing at `public/`, and the app already installed with a working `.env`.

## 1. Before you touch anything

```bash
# Database dump. Single transaction, so it is consistent without locking writes.
mysqldump --single-transaction --routines --triggers --no-tablespaces \
  -u USER -p DATABASE > ~/backup-$(date +%F-%H%M).sql

# The environment file and uploaded media, which no dump covers.
cp .env ~/env-$(date +%F-%H%M).bak
tar czf ~/storage-$(date +%F-%H%M).tar.gz storage/app/public
```

Keep both files until the new code has been running for a day.

## 2. The deploy, in order

```bash
php artisan down --retry=60                          # 1. visitors see a maintenance page, not a half-deployed app
git pull                                             # 2. or unzip the bundle; the working tree must match HEAD
composer install --no-dev --optimize-autoloader      # 3. production dependencies only
php artisan storage:link                             # 4. once per install; skip if public/storage already exists
php artisan migrate --force                          # 5. the schema, see section 3
php artisan config:cache                             # 6. cache the environment
php artisan route:cache                              #    (checked: this codebase caches cleanly)
php artisan view:cache
php artisan event:cache
php artisan queue:restart                            # 7. workers finish the current job and reload the new code
php artisan up                                       # 8. back online
```

Two of those are easy to skip and both matter:

- **`storage:link`** must run before anyone uploads an avatar, a cover image or a CV. Without it the files are written to `storage/app/public` and the browser gets 404s.
- **`queue:restart`** must run after every deploy. A worker that started before the deploy keeps running the old code until it is restarted.

### The `.env` values that decide whether the site works

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-host            # used in emails, sitemap and links
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=jobhunter
DB_USERNAME=...                      # not root
DB_PASSWORD=...
QUEUE_CONNECTION=database            # emails and notifications go through the worker
CACHE_STORE=database
SESSION_DRIVER=database
FILESYSTEM_DISK=public
MAIL_MAILER=log                      # stays log until SMTP details are supplied
```

The database user needs `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES` on the app database, because migrations create and alter tables.

## 3. The migrations, in order

51 migrations, run in filename order by `php artisan migrate --force`. They are additive: **no migration updates, inserts or deletes a row** - checked by search, every migration only creates tables or adds columns and indexes. The only table that grows during a deploy is `migrations` itself.

| Migration | Phase | What it does |
|---|---|---|
| `0001_01_01_000000_create_users_table.php` | - | creates users, password_reset_tokens, sessions |
| `0001_01_01_000001_create_cache_table.php` | - | creates cache, cache_locks |
| `0001_01_01_000002_create_jobs_table.php` | - | creates jobs_queue, job_batches, failed_jobs |
| `2026_12_01_114027_create_permission_tables.php` | - | schema change |
| `2026_12_01_120000_phase1_foundation.php` | 1 | creates user_profiles, skills, languages, candidate_profiles, candidate_preferences, candidate_experiences, candidate_educations, certifications, candidate_skills, candidate_languages, audit_logs; alters users |
| `2026_12_01_130000_phase2_job_aggregation.php` | 2 | creates sources, companies, company_career_pages, jobs, source_job_records, source_scan_logs, duplicate_detection_logs |
| `2026_12_01_150000_phase2_checks.php` | 2 | alters jobs, source_scan_logs |
| `2026_12_01_160000_phase2_source_controls.php` | 2 | alters source_job_records, source_scan_logs, sources |
| `2026_12_01_170000_phase2_health_metrics.php` | 2 | creates source_health_metrics |
| `2026_12_01_190000_phase3_search_and_states.php` | 3 | creates job_user_states, source_credentials; alters jobs, source_job_records |
| `2026_12_01_200000_phase2_company_scan_stats.php` | 2 | alters source_scan_logs |
| `2026_12_01_210000_phase4_cvs.php` | 4 | creates cvs |
| `2026_12_01_220000_phase4_cv_parsed.php` | 4 | creates cv_parsed |
| `2026_12_01_230000_phase4_settings_analyses.php` | 4 | creates app_settings, cv_analyses |
| `2026_12_01_240000_phase4_matches.php` | 4 | creates job_matches; alters candidate_preferences |
| `2026_12_01_250000_phase4_optimizations.php` | 4 | creates cv_optimizations; alters cvs |
| `2026_12_02_030000_phaseA_job_intelligence.php` | A | alters jobs |
| `2026_12_02_040000_phaseA2_split_scores_fx_evidence.php` | A2 | alters jobs |
| `2026_12_02_050000_phaseB_ai_usage.php` | B | creates ai_usage_logs |
| `2026_12_02_060000_phaseB_ai_results_credits.php` | B | creates ai_results, ai_credit_ledger |
| `2026_12_02_070000_phaseC_applications.php` | C | creates applications, application_events |
| `2026_12_02_080000_phaseD_companies.php` | D | alters companies |
| `2026_12_02_090000_phaseE_notifications.php` | E | creates notifications, notification_preferences |
| `2026_12_02_100000_phaseF_market.php` | F | creates market_snapshots |
| `2026_12_02_110000_phaseD2_company_discovery.php` | D2 | creates company_enrichment_reviews; alters companies |
| `2026_12_02_120000_phaseG_admin_intelligence.php` | G | creates scheduled_task_runs |
| `2026_12_02_140000_phaseI_monetisation.php` | I | creates plans, subscriptions, invoices |
| `2026_12_03_060000_phaseJ_company_directory.php` | J | creates company_source_links; alters companies |
| `2026_12_03_080000_phaseK_ux_prefs.php` | K | alters users |
| `2026_12_03_090000_phaseL_saved_searches.php` | L | creates saved_searches |
| `2026_12_03_100000_phaseN_company_watches.php` | N | creates company_watches |
| `2026_12_03_142700_create_personal_access_tokens_table.php` | - | creates personal_access_tokens |
| `2026_12_03_210000_phaseP_keyless_registries.php` | P | alters companies |
| `2026_12_04_090000_phaseT_employer_platform.php` | T | creates employer_members; alters companies, jobs |
| `2026_12_04_100000_phaseP3_public_profile.php` | P3 | creates candidate_projects; alters users |
| `2026_12_04_110000_phaseS_social.php` | S | creates connections, follows, posts, post_comments, post_reactions |
| `2026_12_04_120000_phaseC1_company_page.php` | C1 | alters candidate_experiences, companies |
| `2026_12_04_130000_phaseO_otp.php` | O | creates otp_codes; alters users |
| `2026_12_04_140000_phaseN1_social_notifications.php` | N1 | alters notification_preferences |
| `2026_12_04_150000_phaseC2_company_posts.php` | C2 | alters posts |
| `2026_12_04_160000_phaseMS1_messaging.php` | MS1 | creates conversations, messages |
| `2026_12_04_170000_phaseM1_post_media.php` | M1 | creates post_media; alters plans |
| `2026_12_04_180000_phaseMOD1_moderation.php` | MOD1 | creates content_reports |
| `2026_12_04_190000_phaseP1_interviews.php` | P1 | creates application_interviews |
| `2026_12_04_200000_phaseP1b_interview_reminders.php` | P1b | alters application_interviews |
| `2026_12_04_210000_phaseA2_analytics_indexes.php` | A2 | schema change |
| `2026_12_04_220000_phaseSEO2_source_public_visible.php` | SEO2 | alters sources |
| `2026_12_04_230000_phasePF1_profile_sections.php` | PF1 | creates candidate_publications, candidate_awards, candidate_volunteer_experiences |
| `2026_12_04_231000_phasePF2_recommendations_endorsements.php` | PF2 | creates profile_recommendations, skill_endorsements |
| `2026_12_04_233000_phaseBLK1_user_blocks.php` | BLK1 | creates user_blocks |
| `2026_12_04_235000_phaseSRCH1_people_search_indexes.php` | SRCH1 | alters candidate_profiles, users |

Note on names: the queue table is `jobs_queue`, because `jobs` is the job board itself. The Spatie permission migration creates `permissions`, `roles`, `model_has_permissions`, `model_has_roles` and `role_has_permissions`.

## 4. What has to be running for the site to be complete

### Cron, one line

```cron
* * * * * cd /path/to/globaljobhunter && php artisan schedule:run >> /dev/null 2>&1
```

That single entry runs everything the app schedules, all defined in `routes/console.php`:

| Command | When | What it does |
|---|---|---|
| `sources:dispatch` | every 30 seconds | imports jobs from enabled sources; every source ships disabled, so it does nothing until one is turned on |
| `jobs:expire` | daily 03:30 | closes jobs past their expiry |
| `notifications:send --kind=daily` | daily 08:00 | the daily match digest |
| `notifications:send --kind=weekly` | Monday 08:00 | the weekly match digest |
| `notifications:send --kind=followups` | daily 07:30 | application follow-up reminders |
| `notifications:send --kind=alerts-daily` | daily 08:10 | saved-search alerts, daily |
| `notifications:send --kind=alerts-weekly` | Monday 08:10 | saved-search alerts, weekly |
| `notifications:send --kind=watch-alerts` | daily 08:20 | company watch alerts |
| `notifications:send --kind=interviews` | hourly | interview reminders for interviews in the next 24 hours |

All of them are safe when there is nothing to send: they read the database and write nothing.

### Queue worker, under supervisor

```ini
[program:jobhunter-worker]
command=php /path/to/globaljobhunter/artisan queue:work --sleep=3 --tries=3 --max-time=3600
directory=/path/to/globaljobhunter
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/jobhunter-worker.log
stopwaitsecs=3600
```

`--max-time=3600` makes each worker recycle hourly, which bounds memory growth. After every deploy: `php artisan queue:restart`.

## 5. If a migration fails

1. **Do not run `migrate` again blindly.** Run `php artisan migrate:status` first: it shows exactly which migrations ran and which are pending.
2. Read the error. The three realistic ones:
   - *Table already exists*: a previous attempt created the table but did not record the migration. Confirm the table is the one that migration creates, and if it is, `DROP TABLE` it and re-run. If it has data, stop and restore the dump instead.
   - *Foreign key constraint fails*: a referenced table is missing, which means the migration order was disturbed. Restore the dump and run `php artisan migrate --force` from a clean state.
   - *Connection or permission errors*: fix the database user, then re-run. Nothing has been written.
3. **If in doubt, restore**: `mysql -u USER -p DATABASE < ~/backup-...sql` and deploy again once the cause is known. Every migration in this project has a working `down()`, so `php artisan migrate:rollback --step=N` is also available, but a restore is the safer undo on a real install.
4. **Never edit a migration that has already run.** Write a new one.

## 6. Rollback

```bash
php artisan migrate:rollback --step=4     # undoes the four newest migrations, in reverse order
php artisan migrate --force               # forward again
```

This was tested: the four newest migrations (PF1, PF2, BLK1, SRCH1) roll back and re-apply cleanly against a copy of a real database, with no data change to any pre-existing table (section 7).

Rolling the *code* back is a separate step: check out the previous commit, `composer install --no-dev`, `php artisan migrate:rollback --step=N` only if that code cannot run against the new schema, then `config:cache`, `route:cache`, `queue:restart`.

## 7. The migration path, proved on a copy of a real database

Not a claim, a run. On the dev box, against a dump of the working database:

- Dump: `mysqldump --single-transaction` of the real `jobhunter` database, 31 MB, 77 tables, including 3,984 jobs, 4,075 source records, 265 companies.
- Restored into a scratch database, then `php artisan migrate:rollback --step=4` took the four newest migrations back off it, then `php artisan migrate --force` ran them forward again.
- **Row counts, every table, before and after:** all 71 tables that existed before the round trip kept exactly the same row count. The only row difference anywhere was `migrations`, 47 -> 51, which is the four migrations recording themselves.
- **Tables added:** `candidate_publications`, `candidate_awards`, `candidate_volunteer_experiences`, `profile_recommendations`, `skill_endorsements`, `user_blocks`. All empty, as expected on an existing install.

What that does and does not prove: it proves the newest four migrations are safe on real data and that the rollback is real. It does not re-run the older 47 one by one against an old dump; those are all table-creating or column-adding migrations with no row updates, which is why the check above (no row changed) is the meaningful bar.

## 8. Smoke checks after the deploy

Signed in as a candidate: the dashboard loads with real counts, the profile saves, `/people` finds a public profile, a message thread opens, `/notifications` lists rows. Signed out: the landing page and `/login` load, `/sitemap.xml` and `/robots.txt` respond, and a private profile at `/p/...` returns 404. Then `php artisan queue:work --once` to confirm a worker can run, and check `storage/logs/laravel.log` is empty of errors.

## 10. Production checklist (tick each one on the server)

- [ ] `APP_ENV=production` and `APP_DEBUG=false` in `.env`. Debug on would show stack traces and environment values to visitors.
- [ ] `APP_KEY` generated on the server (`php artisan key:generate`), not copied from a dev machine, and `.env` is not in Git (`git ls-files | grep '^\.env'` prints nothing).
- [ ] `APP_URL=https://your-host`, and HTTPS works end to end.
- [ ] `SESSION_SECURE_COOKIE=true` (it also defaults to on when `APP_ENV=production`). Cookies are already HttpOnly and SameSite=Lax.
- [ ] HTTP redirects to HTTPS at the web server (nginx: `return 301 https://$host$request_uri;`). The app does not do this itself.
- [ ] HSTS: the app sends `Strict-Transport-Security` only on HTTPS requests. Check with `curl -sI https://your-host | grep -i strict`. Only keep it once you are sure HTTPS will stay.
- [ ] The web server must not execute PHP under `/storage` or `/uploads`, and the document root is `public/` only.
- [ ] CVs are private: they live in `storage/app/private` and are served only by signed, 10-minute links. Confirm `https://your-host/storage/cvs/` returns 404.
- [ ] More than one app server: set `CACHE_STORE=redis` (or another shared store) and `SESSION_DRIVER=redis` or `database`. Rate limits (login, OTP, messaging, posting, AI) are kept in the cache, so a per-server cache would give each server its own count.
- [ ] Queue worker running under supervisor, and `php artisan queue:restart` after every deploy (section 4). Without it emails and notifications never send.
- [ ] Cron line from section 4 installed (it only runs what an admin has enabled; all sources ship disabled).
- [ ] Database user is not root and has only the grants listed in section 2.
- [ ] `composer audit` and `npm audit` clean before each release.
- [ ] Off-site backup of the database dump and `storage/app` configured (section 1 shows the commands).

## 9. Still open at deploy time

- No PHP 8.2 binary exists on the dev box (it runs 8.3), so the first real 8.2 run happens on his server. Nothing in the code requires 8.3.
- SMTP, the media storage destination, the payment provider and the AI keys are not supplied yet: mail stays on the `log` mailer, media stays on the local public disk, and no payment or AI call is made.
- The `Sitemap:` line in `robots.txt` still points at a placeholder until the real host is known.
- Every job source ships disabled; enabling one is a deliberate admin action, and Arbeitnow additionally needs their written commercial agreement.

## 11. Checks that were never run here (UNVERIFIED)

These are written down so they can be run on the server. Nothing below has been executed by the build.

### Docker Compose (Docker is not installed on the build box)

`docker-compose.yml` starts only MySQL 8. It has never been started. On a machine with Docker:

```bash
export DOCKER_MYSQL_ROOT_PASSWORD='choose-one-in-your-shell'   # not stored in any file
docker compose config -q && echo "compose file parses"
docker compose up -d mysql
docker compose ps                                             # mysql should become "healthy" within about 100 seconds
docker compose exec mysql mysqladmin ping -h 127.0.0.1 -p"$DOCKER_MYSQL_ROOT_PASSWORD"   # prints: mysqld is alive
docker compose exec mysql mysql -uroot -p"$DOCKER_MYSQL_ROOT_PASSWORD" -e "SHOW DATABASES LIKE 'jobhunter%';"   # shows jobhunter
```

Then create the app user with the grants from section 2, point `.env` at `127.0.0.1:3306`, run `php artisan migrate --force`, and run the smoke checks in section 8. Stop with `docker compose down` (add `-v` only if you want to delete the data volume). If any command above fails, Docker support is not working and should be treated as untested.

### ffprobe and uploaded video

Uploaded video is now probed with ffprobe before anything is stored. **The server needs ffprobe or video uploads are refused** (fail closed): `sudo apt install ffmpeg` (ffprobe ships with it), or set `FFPROBE_PATH=/full/path/to/ffprobe` in `.env`. Limits are in `config/media.php`: 120 seconds, largest frame 1920x1080 in either orientation, plus the existing 25 MB cap. The probed length and size are stored in `post_media` (migration `2026_12_06_100000`, additive). Videos stored before this change have empty values there.

Check on the server (UNVERIFIED there; verified only on the build box):

```bash
ffprobe -version | head -1
php artisan tinker --execute="dump(config('media'))"
```

Then post a short real MP4 as a candidate (accepted, and `post_media.duration_ms` is filled) and a text file renamed `.mp4` (refused with an error under the composer). Without ffprobe the error reads that the video checker is not installed.
