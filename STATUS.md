# STATUS (Phase 1, updated 2026-12-01 13:47 EET)

Sections 25 to 29 of the Master Prompt had not been received when this was written. Only sections 1 to 24 are covered.

## Environment (measured)
Ubuntu 22.04.5, unprivileged user, 1 CPU, 1.9 GB RAM, no Docker. PHP 8.3.12 (static CLI), Composer 2.11.3, MySQL 8.0.40 (user-space), Node 22.
Laravel 13.44.1, Livewire 4.4, spatie/laravel-permission 8.5, pragmarx/google2fa 9.1, Pest 4.7.

## Verified test results (real MySQL 8.0.40, database jobhunter_test)
Command: `. ~/env.sh && cd ~/projects/globaljobhunter && . scripts/dev-mysql.sh && php vendor/bin/pest`
Result:  Tests: 52 passed (194 assertions); Duration: 3.64s;
Bugs the tests found and that were fixed: users created without an explicit status had a null status; admin suspend used mass assignment on a guarded column; account deletion re-inserted the user on logout; audit insert after delete broke a foreign key.

## Database isolation (verified)
- `jh_test` has ALL on jobhunter_test only. `jh_app` has ALL on jobhunter only.
- Manual check as jh_test against jobhunter: SELECT gave ERROR 1044 Access denied; CREATE TABLE jobhunter.probe gave ERROR 1142 CREATE command denied; DELETE FROM jobhunter.users gave ERROR 1142 DELETE command denied.
- Manual check as jh_app against jobhunter_test: ERROR 1044 Access denied.
- Guards: tests/bootstrap.php (before boot) requires driver mysql, database jobhunter_test, user jh_test, local host. Setting DB_USERNAME=jh_app made the run refuse to start. tests/TestCase.php also refuses any database not ending in _test. tests/Feature/DatabaseIsolationTest.php asserts the cross-database denial inside the suite.
- After the full test run the application database jobhunter still had 0 users.

## Done in Phase 1
Auth (register, login, logout, email verification, password reset, optional TOTP 2FA, password change), roles candidate/admin/super_admin with permissions, policies, candidate profile (all spec fields, experiences, education, certifications, skills, languages, preferences), admin foundation (overview, users with role change and suspend, audit logs), account data export and hard deletion, rate limits on login, register, reset, 2FA, verification resend, security headers, correlation ID, encrypted phone and work authorization and 2FA secret, Blade/Livewire layout and CSS.
Tables: users (extended), user_profiles, skills, languages, candidate_profiles, candidate_preferences, candidate_experiences, candidate_educations, certifications, candidate_skills, candidate_languages, audit_logs, roles, permissions, model_has_roles, model_has_permissions, role_has_permissions, cache, cache_locks, sessions, password_reset_tokens, jobs_queue (renamed so `jobs` is free for job data), job_batches, failed_jobs, migrations.

## Pending in Phase 1
- 2FA recovery codes.
- Candidate-visible CV upload (Phase 4).
- Visual check of the UI in a browser: not done, only HTML output tested.
- Mail delivery not tested against a real SMTP server (log mailer).
- Named rate limiters for search, ai, applications are defined but not yet attached to routes (no such routes yet).
- Admin per-user data access with audit logging is not built; policies deny staff access to candidate profiles.
- Queue worker, scheduler and Supervisor config: Phase 2.

## Blocked / unverified
- Docker Compose: file written, never run.
- Persistent MySQL: processes die when each command ends. Startup is scripts/dev-mysql.sh.
- Production Nginx, PHP-FPM, Supervisor: not testable here.

## Phase 2 (started 2026-12-01): source research
Research report written: docs/SOURCE_RESEARCH.md. No integration code written. No source is Working. Waiting for the user to approve sources. Open items: Adzuna country list and licence, USAJOBS and Remote OK rate limits, Jooble full terms, EURES access request.

## Phase 2: source approval (user approved Remotive, Remote OK, Greenhouse, Lever at 2026-12-01 2:01 PM)
Migration for sources, companies, company_career_pages, jobs, source_job_records, source_scan_logs, duplicate_detection_logs added and run on MySQL (jobhunter and test DB via suite); no rows inserted. Company list of 38 verified boards written to docs/COMPANY_LIST.md, awaiting user approval. Company-specific discovery stays disabled. Adapters not started yet. Nothing Working yet. USAJOBS and Jooble to be prepared but disabled; Adzuna and EURES postponed.

## Phase 2: source integration evidence (2026-12-01 ~2:08 PM Cairo)
Tests: `php vendor/bin/pest` on MySQL jobhunter_test: 60 passed, 222 assertions (8 new mocked-HTTP tests: normalising, no unrelated merge, idempotent ingest, Remote OK legal row skipped, cross-source merge into one canonical job with 2 source records, failure counting, disabled source and invalid rows, run lock).
Real retrieval (one request each, via `php artisan sources:run <key> --force`), stored in database jobhunter:
- Remotive: scan log #1 success, fetched 16, created 15, updated 1 (one duplicate inside the feed merged by fingerprint). 16 source_job_records. Status set to working. Source remains disabled for scheduling; Remotive allows max about 4 fetches a day.
- Remote OK: scan log #2 success, fetched 100, created 100. 100 source_job_records. Status set to working. Still disabled for scheduling.
- jobs table now holds 115 real jobs from the two feeds (no fake data). Attribution text stored on the source rows; the UI must show "Source: Remotive/Remote OK" with the original link, not built yet.
- Greenhouse, Lever: adapters NOT written yet. USAJOBS, Jooble: rows exist, disabled, pending credentials. Adzuna, EURES: approval_required, no adapter.
- Dispatcher (30 s) and scheduling not built yet.

## Pre-scheduling checks for Remotive and Remote OK (Dec 1, 2026, ~2:12 PM Cairo)

Suite on MySQL (jobhunter_test): 69 passed, 260 assertions. Both sources remain `enabled=0` in jobhunter. Nothing is scheduled to run for them.

1. Breakdown (from source_scan_logs and duplicate_detection_logs in jobhunter):
   - Remotive scan 1: fetched 16, new 15, merged 1, updated 0, rejected 0.
   - Remote OK scan 2: fetched 100, new 100, merged 0, updated 0, rejected 0.
   - The old scan 1 row said "updated 1"; the duplicate log shows that row was a merge, so the row was corrected. Rejected counts did not exist then; the logs showed no rejections, and the Remote OK legal-notice row is skipped by the adapter, not counted. New columns merged_count and rejected_count apply to every scan from now on.
   - Totals: 115 jobs, 116 source records, duplicate log 115 new and 1 merged.
2. Attribution and original links: new candidate page /jobs (login required). Each job shows the source attribution text and a "View original posting" link (rel noopener noreferrer nofollow) for every source that lists it. Tested with Livewire and an HTTP request. Not checked in a real browser or visually.
3. Expiry: `php artisan jobs:expire --days=14`, scheduled daily at 03:30. A job expires only if it is unseen for the cutoff and every source listing it has scanned successfully since it was last seen, so a failing source never expires jobs. Expired jobs are hidden from candidates and are reactivated when listed again. Four tests. Run on real data: 0 expired, as expected.
4. Idempotency: mocked HTTP, three repeated runs of the same feed give the same job and record counts, and the second run shows 0 new, 0 merged, 3 updated. No real refetch was made, to respect Remotive's limit.
5. Rate limits and intervals: SourceDispatcher checks enabled, status=working, poll interval (360 min), minimum request gap, a Remotive cap of 4 requests per rolling 24 h, and a cache lock per source. Tested with mocked HTTP: disabled sources send no request, a second dispatch inside the interval sends nothing. `schedule:list` shows sources:dispatch every 30 seconds. Not verified: the numeric Remote OK and USAJOBS rate limits (provider docs give none), so those are conservative defaults of my own.
6. Sources stay disabled: confirmed in the sources table (all 8 enabled=0).

Still not done: Greenhouse and Lever adapters (company discovery blocked until the user approves the 38-company list, no company is enabled), USAJOBS and Jooble adapter code (keys must come through a vault), admin reversal of merges, source_health_metrics and aggregation_runs tables, an admin page to enable sources.

## Greenhouse/Lever adapters, limits, merge reversal, admin pages, browser E2E (Dec 1, 2026, ~2:37 PM Cairo)

Verified:
- Unit/feature suite on MySQL jobhunter_test: 81 passed, 327 assertions.
- Browser E2E (Playwright core driving system Google Chrome 157, app served with APP_ENV=testing on jobhunter_test, fixture data via fake HTTP): 7 of 7 steps passed. Run with `scripts/e2e.sh`. Covers login redirect, sign-in, job list, a job merged from two sources showing both attribution lines and both original links (rel noopener noreferrer nofollow, target _blank), a single-source job link, live search, and a 403 on /admin/sources for a candidate. Screenshot inspected: attribution and links render correctly. The admin pages have no browser test yet (only Livewire tests).
- The E2E seeder refuses to run unless APP_ENV=testing and the database is jobhunter_test. After the run, jobhunter still had 115 jobs, 0 users and 0 enabled sources.
- Greenhouse and Lever adapters: tested with mocked HTTP only (ingest, original links, case-sensitive Lever slug, EU host, unapproved board refused with no request, dispatcher never builds an adapter for unapproved or disabled boards). Their status stays pending_credentials. They are NOT marked working because no real fetch was done. No company is stored, approved or enabled.
- Rate limits: configurable per source (max_requests_per_day, poll interval, request gap). Labelled in the DB and admin UI: only Remotive is "documented" (about 4 calls a day advised, more than 2 per minute blocked, per provider docs found in research). Everything else is "ours".
- HTTP 429: not retried, Retry-After parsed (seconds or HTTP date), 1 hour fallback, source paused even for forced runs, scan log outcome rate_limited. Tested with mocked responses. Not seen against a real provider.
- Merge reversal: tested. Record id, external id, links, source and first_seen kept; merge history kept, a reversed row and an audit entry added; a later scan does not re-merge.
- Admin /admin/sources and /admin/merges: Livewire-tested. Enable is refused for approval-required sources, missing credentials, no verified fetch, and Greenhouse/Lever with no approved board.
- All 8 sources enabled=0.

Unverified / not done:
- Greenhouse and Lever real fetches (blocked on the user approving the 38-company list).
- USAJOBS and Jooble adapter code (keys must come through a vault link, not chat).
- Numeric rate limits for Remote OK, USAJOBS, Jooble, Greenhouse, Lever (none found in docs).
- source_health_metrics and aggregation_runs tables.
- Docker Compose is untested.
- The sidebar brand still shows "Laravel" (APP_NAME not set).

## USAJOBS and Jooble adapters, health metrics, admin browser tests (Dec 1, 2026, ~2:40 PM Cairo)

Verified:
- Suite on MySQL jobhunter_test: 87 passed, 346 assertions.
- Browser E2E (`scripts/e2e.sh`): jobs page 7 of 7 steps, admin pages 8 of 8 steps passed, on the isolated test DB with fixture data. Admin steps: sign in, all eight sources listed and disabled, credentials status and "provider" vs "ours" limit labels visible, enabling an approval-required source refused with a reason, enabling USAJOBS refused for missing credentials, enabling Greenhouse refused without an approved board, enabling and disabling a verified source with next-run display, separating a merged record. Admin screenshot inspected.
- APP_NAME is now "Global Job Hunter" in .env.example and .env.testing (.env already had it). The sidebar shows it.
- USAJOBS and Jooble adapters exist and are tested with mocked HTTP only (headers, POST body, mapping, no request without credentials). Keys are read only from the server environment (USAJOBS_API_KEY, USAJOBS_USER_AGENT_EMAIL, JOOBLE_API_KEY), never from the database or chat. The dispatcher builds them only when those are set, and they cannot be enabled before a verified real fetch.
- source_health_metrics: a daily row per source (runs, successes, failures, rate_limited, fetched, created, rejected), tested for success, failure and 429. It only counts runs from now on, so the two earlier real scans are not in it.
- jobhunter after the E2E runs: 115 jobs, 0 users, 0 enabled sources.

Unverified:
- The USAJOBS and Jooble request and response formats are written from public docs and have never touched the live APIs (no keys). Jooble terms were only partly read.
- Greenhouse and Lever are mocked-only. No real company fetch. Numeric rate limits other than Remotive's are unknown.
- aggregation_runs table not built (scan logs and health metrics cover the need so far).
- Docker Compose is untested.

Blockers: the user's approval of the 38-company list, and his USAJOBS and Jooble keys via a vault link (not requested yet).

## Greenhouse and Lever first monitored sync (Dec 1, 2026, 6:33 to 6:37 PM Cairo)

User approved the 38-company list (msg 45200794) with a rollout policy. Done: `boards:import-approved` stored all 38 boards, `approved=1` only for rows 1 to 24 (Gulf/Egypt group), the 14 global boards are stored with approved=0 and enabled=0 and were not fetched. A board is set enabled=1 only after its own successful sync. The Greenhouse and Lever sources stay enabled=0, so no scheduled run exists. All other sources untouched (Remotive/Remote OK records still 116, no request to USAJOBS, Jooble, Adzuna, EURES).

Run: 4 batches of 6 boards (`boards:sync`), one request per board, 4 s apart, stop on 429. Real HTTP, written to jobhunter. All 24 boards: outcome success, 0 rejected, 0 rate limited. Per-board counts are in source_scan_logs (company_career_page_id) and printed by `php artisan boards:verify`.
Totals first pass: fetched 3,668 postings, 3,574 stored as distinct jobs (merged rows are same title+company+location listed more than once on a board), jobs total now 3,689, source records 3,779.
One problem found and fixed: Databricks had 2 rows fail (location text over 255 chars). Fixed by truncating the stored location (full text still feeds the dedup fingerprint), regression test added, and Databricks re-fetched once: fetched 883, new 2, updated 881, 0 duplicates. That is also a real idempotency proof.
Checks: 0 non-https or empty links; every record keeps its original link and apply link; 0 blank locations; 0 duplicate fingerprints; 0 cross-source merges with Remotive/Remote OK (no overlap found); 208 jobs in Egypt, UAE, Saudi, Qatar, Kuwait, Bahrain or Oman. Country and city are inferred from location text (about 77 percent of jobs got a country); Lever ISO codes are converted to country names.
Observations: Databricks, MongoDB, Datadog and Coinbase links point to the company's own careers site (Greenhouse embeds), not greenhouse.io. Rows 14 to 24 have only 1 to 4 Gulf jobs each out of hundreds, so the database now holds mostly non-Gulf jobs. A Gulf-only filter per board is possible, user decision.
Greenhouse and Lever sources are now status=working (real fetch plus database write verified), still enabled=0.
Tests: 103 passed, 365 assertions on MySQL.

## Phase 3: search, filters, job detail, saved states, credentials page (Dec 1, 2026)

Built: real MySQL search over the jobs table (FULLTEXT on title and description plus filters), filters for country, city, remote, job type, experience level, minimum salary, company and source, sorting, pagination (20 per page), URL-persisted state, full job detail page (/jobs/{job}) with original link, apply link, source records and publish date, sanitized descriptions, saved/favorite/applied per user with tabs, multi-source merge preserved. Migration 2026_12_01_190000 adds city and composite indexes (status+published, status+country+published) and the job_user_states and source_credentials tables. Admin page /admin/credentials takes USAJOBS and Jooble keys: needs the admin's own password, stored encrypted, never displayed back, audit log records names only. No source or company was enabled by Phase 3.

Real search evidence (read-only on jobhunter, 3,689 active jobs): Egypt 51, UAE 19, Saudi Arabia 40, remote 965, junior 71, q=laravel 3, full_time 766; source greenhouse 2,485, lever 1,089, remotive 15, remoteok 100. Typical queries 1 to 45 ms; EXPLAIN shows the composite and FULLTEXT indexes in use.

Tests (MySQL, jobhunter_test): Pest 119 passed, 465 assertions. Playwright E2E on the test DB: jobs page 7/7, admin 8/8, Phase 3 13/13 (pagination, each filter, URL persistence, sorting, detail and XSS safety, merged job, saved/favorite/applied persistence, other-user isolation, credentials page). Screenshots: p3-filters, p3-detail, p3-saved, p3-credentials.

Unverified / limits: country, city and level are inferred from text (about 77 percent got a country). The salary filter only matches jobs that state a salary. "Applied" is a manual mark only; nothing is auto-submitted. USAJOBS and Jooble keys are not entered yet (the user does it on the admin page). The 14 global boards are untouched. Docker Compose is untested.

## Gulf & Egypt Only filter (Dec 1, 2026, user msg 45365860)

Optional toggle on the Jobs page, default off (All Jobs), saved in the URL (gulf_only). Scope: jobs whose stored country is Egypt, Saudi Arabia, United Arab Emirates, Oman, Qatar, Kuwait or Bahrain, using the existing country index (EXPLAIN key jobs_country_index, no full table scan). Remote jobs are included only when their own location text names one of those countries; Remote with no country, Worldwide, EMEA or another country is not treated as eligible. Jobs with unknown location stay in All Jobs and stay searchable. No job was deleted or hidden from All Jobs. No source or company setting changed; the 14 global boards untouched.
Enricher now reads "Remote - Saudi Arabia", "Saudi Arabia (Remote)" and "Dubai - Hybrid" (it returned no country before). `jobs:enrich` (fills only empty values) was run once on jobhunter: 310 jobs updated.
Real jobhunter counts (3,689 active): All Jobs 3,689. Gulf & Egypt Only 211 (Egypt 51, Saudi Arabia 40, UAE 107, Qatar 5, Kuwait 8, Oman 0, Bahrain 0). Gulf & Egypt Only + Remote 24. Remote overall 965. Unknown country 621 (visible in All Jobs only).
Tests: Pest 122 passed, 485 assertions (MySQL). Playwright E2E: 7/7, 8/8, 14/14 (includes the Gulf step with a remote Saudi job, a remote Worldwide job and an unknown-location job).

## Phase 4: Candidate Intelligence (status: built and tested with MOCK AI; real AI provider NOT verified)

### Evidence (run 2026-12-01)
- Pest on MySQL (jobhunter_test): 171 passed, 835 assertions.
- Playwright E2E (real Chrome, real queue worker, test DB): jobs-page 7, admin 8, phase3 14, phase4 10 steps passed.
- The E2E run found and fixed a real bug: the CV "Upload CV" button was broken in a browser because the Livewire method was named `upload`, which collides with Livewire's own JS `$wire.upload`. Unit tests did not catch it. Renamed to `saveCv`.

### What each part does and how it was verified
| Part | Verified by |
|---|---|
| 1 CV management (PDF/DOCX, private disk, owner only, versions, default, permanent delete) | Phase4CvTest (9), E2E upload + 404 for other users in the browser |
| 2 Extraction, parsing, manual correction (original text kept) | Phase4ParsingTest (8), synthetic PDF/DOCX fixtures, E2E review page |
| 3 AI analysis (validated JSON, status, retries, daily limit, dedupe by input hash) | Phase4AiTest with MOCK providers only |
| 4 Matching (0-100, weights from /admin/settings, stored results, incremental recompute) | Phase4MatchingTest (12); 3,700 jobs scored in 0.34 s; read-only run on the real 3,689 jobs took 1.2 s |
| 5 CV optimisation (per-job version, change review, no invented facts, original untouched) | Phase4OptimizeTest (6), MOCK AI answers |
| 6 Dashboard (CVs, analysis, top matches, missing skills, versions, analysis history) | Phase4DashboardTest (1), E2E dashboard step |

### Mock AI versus real provider (do not mix these up)
- Every AI test uses a fake provider. They prove our request building, JSON validation, error handling, retries, ownership and the guards against invented numbers. They do NOT prove that OpenAI, Anthropic or Gemini accept our requests or return what we expect.
- No key exists on this server. No real provider call has been made. The three provider classes are therefore UNVERIFIED against the real APIs.
- Real check, to run after the admin enters a key on /admin/credentials and picks the provider on /admin/settings: `php artisan ai:check`. It sends one fixed tiny prompt with no CV data, prints status and token counts, never the key. Only an "OK" line from it counts as a real result. It is never run by the test suite.

### Known limits and not built
- Optional AI re-rank of top matches: NOT built.
- Jobs with no recognised skills can still score about 60 to 67. The stored jobs.experience_level is crude (1,591 tagged "lead"); the matcher reads seniority from the title instead.
- Optimised CVs are generated as a plain DOCX from the parsed data (simple layout, not the original design).
- Text extraction of PDFs needs `pdftotext` (poppler-utils) on the server. Scanned PDFs without text are reported as unreadable (no OCR).
- Salary is scored only when both sides have salary data.

### Deployment needs
- poppler-utils installed; a queue worker running with QUEUE_CONNECTION=database (analysis, matching, optimisation run on the queue).
- An AI key entered by the admin on /admin/credentials, provider chosen on /admin/settings.
- Docker Compose remains unverified.

## UI/UX redesign (all pages, no logic changes)
- Design system in one stylesheet (public/css/app.css): dark navy fixed sidebar with icons, light content area, purple accent, cards, kanban-style job cards (Jobs and Recommended jobs), restyled forms, tables, tabs, filters and pagination.
- Layout: resources/views/layouts/app.blade.php (sidebar and mobile top bar with a CSS-only drawer menu, no extra JS), layouts/guest.blade.php, components/icon.blade.php.
- Markup-only changes: job and match cards wrapped in a grid with chips, dashboard sections in a 2-column grid. No PHP logic, routes, database or permissions changed. Every data-testid and aria-label used by the tests is unchanged.
- Evidence (2026-12-01): Pest on MySQL 171 passed, 835 assertions (one earlier run showed a single failure in Phase4MatchingTest while a leftover E2E queue worker was still running on the shared test DB; it passed 3 times alone and 2 times in full runs after the stray processes were killed). Playwright: jobs-page 7, admin 8, phase3 14, phase4 10 steps passed.
- New e2e/screens.e2e.mjs opens 22 pages on desktop (1366 px) and mobile (390 px, touch, 2x): welcome, login, register, forgot-password, reset-password, dashboard, jobs, job detail, recommended jobs, my CVs, CV review, CV optimise, profile, security, privacy, and 7 admin pages. Every page returned 200 with no horizontal overflow and no JS errors; the mobile menu is closed by default, opens and closes. Screenshots are saved as ui-<desktop|mobile>-<page>.png.
- Not checked: the verify-email and two-factor challenge pages (they need an unverified user or an active 2FA session; they share the guest layout and were not opened). Browsers tested: Chrome only (desktop and a mobile viewport emulation, not a physical phone). Right-to-left (Arabic) layout is not designed or tested.

## Phase A: Job Intelligence (2026-12-02)

**Done and verified**
- Migration `2026_12_02_030000_phaseA_job_intelligence` (additive, nullable columns only): remote_eligibility (+reason, at), quality_score/details, salary_period/basis, salary_min/max_usd_year. Applied to the real DB `jobhunter`: 3,689 jobs before and after; a checksum over title, description, location, country and salary_max and the max(updated_at) were identical before and after the backfill.
- Real backfill (`jobs:backfill-intelligence`, idempotent, writes only the new columns): remote_eligibility = confirmed_target 5, location_only 26, other_regions 6, unknown 928, null (not remote) 2,724. Average completeness score 72; 41 jobs have a detected salary period (26 of them assumed yearly).
- "Gulf & Egypt Only" + Remote now shows confirmed_target only. All Jobs and the other modes keep everything. No jobs were deleted.
- Admin page /admin/job-intelligence (staff only): eligibility counts, freshness, completeness distribution, per-source reliability from recorded runs, recent import runs.
- Tests: Pest 181 passed (893 assertions) on MySQL jobhunter_test. Playwright: phase3 14 steps passed (assertion updated: Dubai-remote is location_only, so only the confirmed Saudi remote job shows). Screens run produced the new admin page screenshot (desktop and mobile).

**Limits**
- Remote eligibility is read from posting text; "confirmed_target" means the text names one of the 7 countries, not that the employer verified it.
- The quality score measures completeness only.
- config/fx.php rates are fixed approximations, not live and not reviewed (reviewed = null). USD salary figures are estimates; unknown currencies get none.
- The job detail page does not show the score or a USD estimate yet.
- Source reliability is based on very few recorded runs (all sources are disabled).
- The screenshot shows E2E fixture data from the test DB, not real jobs.

### Phase A closing pass (2026-12-02, after user feedback)
1. **Remote eligibility split.** `country_mentioned` = a remote location label names a target country ("Remote - UAE"). `explicit_allowed` = the description says candidates in a target country may do the remote work. Both are read from text, not employer-verified; the matched text is stored in `remote_eligibility_evidence` and shown on the job page. "Gulf & Egypt Only + Remote" now shows `explicit_allowed` only. Real DB after backfill: country_mentioned 5 (GitLab x2, Coinbase x3), explicit_allowed 0, location_only 26, other_regions 6, unknown 928, not remote 2,724. So the filter now shows 0 real jobs where it showed 5 before; those 5 are still in All Jobs and in "Gulf & Egypt Only" without Remote.
2. **Salary.** Original currency, min, max stay untouched. Period is used only when the text states it; large numbers are no longer assumed yearly (the 'assumed' basis is retired). USD estimate stores `salary_fx_rate`, `salary_fx_source`, `salary_fx_date`; the page says it is an estimate. Real DB: 42 jobs state a salary, 15 have a stated period (and a USD estimate), 27 have no stated period and get no conversion. The rate table (config/fx.php, as_of 2026-12-02) is a static table written into the code, not fetched from a provider.
3. **Three scores.** `completeness_score` (fields filled in), `quality_score` (6 documented, tested rules: freshness 25, corroboration 15, direct apply link 15, salary with period 15, structure 15, red flags 15; see JobQuality), and matching_score (per candidate, existing MatchEngine). Real DB: completeness average 72; quality average 72. Limit: all jobs were imported yesterday, so freshness gives nearly all of them full marks and quality does not separate them much yet.
4. **Source reliability.** SourceReliability: success/failure/rate-limited rates, consecutive failures, last success, median and p95 run time, all from real scan logs over 30 days. No verdict below 20 counted runs ("insufficient data"). Currently every source shows that.
5. **Job details** show completeness, quality, salary as stated with period, USD estimate with rate source/date, eligibility with evidence, and last verified.

Evidence: additive migration `2026_12_02_040000` applied to the real DB. Jobs 3,689 before and after; checksum over title, description, location, country, salary_min/max/currency and max(updated_at) identical. Backfill `--all` updated 3,689, the next plain run updated 0. Pest 184 passed (932 assertions); Playwright phase3 14, jobs-page 7, admin 8, phase4 10, screens run (desktop and mobile, no overflow).

## Phase B: AI Career (2026-12-02)

**Built and tested. NOT verified with any real provider (no key exists on this server).**

What exists
- Multi-provider core: OpenAI, Anthropic and Gemini adapters (kept from Phase 4), provider chain with automatic fallback, per-attempt usage log (tokens, latency, estimated cost; no prompts, CV text or keys), admin fallback/price settings, per-provider real-check buttons and `ai:check --provider=`, /admin/ai-usage (totals, failures, features, credits ledger).
- Stored, reusable results: table `ai_results` keyed by user, feature and an input hash (CV data, job text, prompt version, optional question). The same input returns the stored answer with no new request and no charge; a changed CV or job gives a new request. Results are private to the user.
- Credits: internal balance (not money), off by default, admin-set cost per feature, admin adjustments in a ledger. A charge happens only in the same transaction that saves a valid answer, once per result (unique ledger row). Failed, retried, invalid or not-configured requests never charge. Low balance and the daily limit block the request before any provider call.
- Features: free rules-based ATS readiness check (works now, runs locally, does not simulate any vendor ATS); free local skills-gap list (from our known skill list); AI ATS review, AI skills-gap plan, interview preparation, application assistant (cover letter and optional form answer; text only, nothing is sent or submitted); AI reranking of the user's top 15 matches (never changes the match score). Pages: /jobs/{id}/ai and a card on /matches.
- Data protection: CV and job text go to the provider only inside a JSON "untrusted data" block under a fixed rules prompt. Answers are validated against a strict schema, extra fields are dropped, tags are stripped, text is length-capped, an invented number in a cover letter refuses the whole answer, a rerank with an unknown or repeated job id is refused. Cover letters flag unfamiliar names.
- Existing CV analysis and CV optimisation now also go through the chain.

Tests (real MySQL): Pest 210 passed (1098 assertions), including each adapter's success and 401/429/503/bad-JSON handling through the manager, credit rules, reuse, privacy, prompt-injection and validator cases. Playwright phaseb 7 steps (free checks, "AI not set up" path, admin settings, credits grant and overdraw refusal, access control), phase4 10 and admin 8 still pass. **All provider HTTP in tests is mocked. This proves our code paths, not that any real provider works.**

Per-provider verification status
- OpenAI: not verified live. Needs a key.
- Anthropic: not verified live. Needs a key.
- Gemini: not verified live. Needs a key.
- Resume analysis, AI ATS review, reranking, skills-gap plan, interview prep and application assistant are **not** declared complete until one real provider run succeeds and its output is checked.

Limits
- Model names are defaults and may need updating when the user picks them. Prices are not built in.
- Provider health is derived from the usage log (success and failure counts per provider); there is no background pinger, to avoid spending tokens.
- The concurrent edge: if a balance drops below the cost between request and completion, the answer is saved and charged 0.

## Phase C: Applications tracker (2026-12-02)

**Built and tested. It records what the user did; it never contacts an employer and never submits an application anywhere.**

What exists
- Tables `applications` (unique per user and job; keeps a copy of title, company, location and link so a removed posting leaves the record intact; `job_id` goes null on delete, no cascade) and `application_events` (created / stage_changed / updated history, notes capped at 500 chars).
- Stages: wishlist, applied, screening, interview, offer, hired, rejected, withdrawn. `applied_at` is set the first time a card reaches "applied".
- `ApplicationTracker`: fromJob (once per job), manual add, move with history, details update (notes, next step, due date), archive/restore. `safeUrl` keeps only valid http(s) links; a `javascript:` or `data:` link is stored as null, so no stored link can be a script.
- Page /applications: kanban board with per-stage columns and counts, a stage select per card, a details panel (notes, next step, due date, full history), archive/restore, and a "N follow-ups due" notice for cards due today or overdue (hired/rejected/withdrawn cards do not count).
- Job page: "Track in my applications" button (adds as wishlist; repeatable clicks return the same card). Marking a job as applied also creates/moves the card to "applied".
- The page header states: moving a card only records it here; nothing is sent to employers and no application is submitted for you.

Tests (real MySQL): Pest 215 passed (1143 assertions). New Phase C tests cover: stage validation, one card per job, history events, applied_at, safeUrl rejecting javascript:/data: links, posting deletion leaving the record, the kanban page (add, move, details, due notice, archive/restore, validation errors), authorization (another user's card is invisible and move/open return 404), and the job page track + mark-as-applied flow with Http::assertNothingSent. Playwright phasec 6 steps (track from job page, kanban move persists, details + due notice, javascript: link not rendered, archive/show-archived, mobile width fits, guest redirected to login). Regression: jobs-page 7, admin 8, phase3 14, phase4 10, phaseb 7, screens desktop+mobile no overflow, /applications added to screens.

Evidence: additive migration `2026_12_02_070000` applied to the real DB (applications, application_events). Screenshots pC-applications.png, pC-applications-mobile.png, ui-desktop-applications.png, ui-mobile-applications.png (E2E fixture data, test DB).

Limits
- No drag and drop; the stage select does the moving.
- No reminders are sent for due follow-ups yet; that is Phase E (notifications).
- No import from email or calendar.

## Phase D: Companies directory (2026-12-02)

**Built and tested. Wikidata and GLEIF integrations verified with real fetches that wrote real rows (3 companies, 2026-12-02, evidence below).**

Licence verification first, as agreed
- GLEIF: LEI Data Terms of Use, section II.3: "The data available through the Access Service are provided under the CC0 licence" (https://www.gleif.org/en/meta/lei-data-terms-of-use). Verified by reading the page on 2026-12-02.
- Wikidata: CC0 (https://www.wikidata.org/wiki/Wikidata:Copyright).
- Both pages still show source attribution links on every company profile anyway.

What exists
- Companies table extended (additive migration 2026_12_02_080000): country, city, industry, description, employee_count, founded_year, legal_name, entity_status, wikidata_qid (+checked-at), lei (+checked-at).
- Wikidata client (wbsearchentities + wbgetentities, descriptive User-Agent): only an exact label match (case/punctuation-insensitive) is accepted, so we never attach the wrong company. GLEIF client (public lei-records API, keyless): the legal name must match after stripping legal suffixes (LLC, Inc, GmbH...). A fuzzy or partial match stores nothing.
- CompanyEnricher fills EMPTY fields only, in a transaction; 429 raises RateLimitedException and stores nothing (shared SourceHttp rule: 429 is never retried, Retry-After is surfaced).
- /companies directory (job counts, country, badges, search) and /companies/{id} (profile, per-source attribution with links and check dates, open jobs). Admin-only "Look up in Wikidata / GLEIF" buttons make one real request each.
- `companies:enrich --source=both --limit=N` manual command (never scheduled; 1s pause between companies; stops on 429).

Real verification (not mocked): `companies:enrich --limit=3 --source=both` against the real APIs on the real DB. Stored: Databricks (Wikidata Q18350420: website, US, San Francisco, software industry, 4000 employees, 2013; GLEIF LEI 984500E549A1FDC76F73, ACTIVE), MongoDB (Q1165204: website, 2009; LEI 549300TPTG69WKWE1Z37, US, Wilmington, ACTIVE), Datadog (Q16248637: US, New York City, IT performance management, 2010; LEI 549300F6JNO0KRPO1K63, ACTIVE). All other companies are not enriched yet; enrichment only ever runs on demand.

Tests (real MySQL): Pest 222 passed (1184 assertions). New Phase D tests: Wikidata parse + exact-match rule + empty-only fill + 'already' skip, GLEIF parse + suffix-insensitive match, 429 stores nothing, directory and detail rendering with attribution and open jobs (expired jobs excluded), candidate 403 on admin lookup buttons, admin lookup writes with exactly 3 HTTP requests, guest redirect. All provider HTTP in tests is mocked; the live proof is the real run above. Playwright phased 6 steps (directory, search, detail + attribution + access control, admin buttons, mobile fit, guest redirect); screens desktop+mobile no overflow, /companies added. Screenshots pD-company.png, pD-companies-mobile.png, ui-desktop-companies.png (E2E fixture data, test DB).

OpenCorporates: report only, at docs/OPENCORPORATES_REPORT.md. Terms read 2026-12-02: free use is personal-only or journalists/NGOs/academics; a commercial platform needs a paid plan (Essentials £2,250/yr, 500 calls/mo). Recommendation: do not subscribe; CC0 sources cover the need. Decision left to the user.

Limits
- Enrichment is exact-match only, so many companies will never match (startups, spelling variants). That is deliberate: no wrong data beats more data.
- No scheduled re-verification; profiles go stale until someone re-runs the command.
- GLEIF city/country come from the legal address, which can be a registered agent's address, not the real HQ.

## Phase D follow-ups: independent discovery + ambiguity guard (2026-12-02)

**Built, tested, and verified against the real database.** Two follow-ups from review are now closed: (1) independent company discovery — the directory is no longer limited to companies behind jobs; (2) shared exact names are never auto-filled without a distinguishing check.

Built
- `companies:discover --source=wikidata|gleif --country=XX --limit=N`: manual command (no schedule), SPARQL/LEI search by country, imports with provenance (discovery_source, discovered_at, wikidata_qid/lei). Stops on 429.
- Companies directory tabs: **Currently hiring** (default) and **All companies**; discovered companies show "not currently hiring" and "discovered via Wikidata/GLEIF" badges.
- Ambiguity guard in CompanyEnricher: when several entities share the exact name, data is applied only if the website host (+2) or a known country (+1) picks one; otherwise nothing is stored and a `company_enrichment_reviews` row (status pending) holds every candidate for an admin.
- Admin review queue at /admin/company-reviews (staff only, second in-component guard): "Use this one" applies one entity (one real source request) or "Dismiss" stores nothing.

Real-database verification (jobhunter, 2026-12-02)
- `companies:discover --source=wikidata --country=EG --limit=5` (one real SPARQL request): 5 companies imported with provenance, e.g. EgyptAir Cargo (Q1319130), discovery_source=wikidata, 0 jobs each.
- Acceptance check: all 5 absent from Currently hiring (0 overlap with the hiring set), searchable in All companies.

Tests (real MySQL): Pest 241 passed (1286 assertions). New PhaseD2 tests (6): shared name with no distinguishing data goes to review and stores nothing; website-host or country disambiguation auto-applies; GLEIF shared legal name picked by country or review; admin pick applies and resolves; Wikidata discovery imports no-job companies with provenance, visible in All, absent from hiring; GLEIF discovery imports legal entities with LEI. Playwright phaseD2 6 steps (tabs, badges, 403 for candidates, admin queue, dismiss, mobile fit); full E2E regression suite re-run green. Screenshots pD2-*.png (fixture data, test DB).

Limits
- Discovery is manual only; no scheduled discovery. The Wikidata country query returns what WDQS has: country can be empty when the item lacks a headquarters-country statement.

## Phase F: Market intelligence (2026-12-02)

**Built and tested. Every figure is a count or average over our own jobs table; no external calls, no AI.**

What exists
- Table `market_snapshots` (additive migration 2026_12_02_100000): active job count, payload, computed_at.
- MarketStats: overview (jobs by country, workplace-type share, companies with most open roles, new jobs per week for the last 4 weeks, counting discoveries including now-expired jobs), skills demand (active job texts naming each known skill, using the exact same Text::skills extraction the matching and skills-gap features use), salary benchmarks per normalized title (stated-period USD estimates only, titles with fewer than 2 such jobs excluded).
- `market:snapshot` command stores a snapshot. Page /market renders the latest snapshot: overview cards, skills table, salary table or an honest "not enough salary data yet". Admin-only "Compute snapshot now" button (candidate gets 403).

Real-DB verification: migration applied; market:snapshot on the real DB computed snapshot #1 from 3,689 active jobs: 25 skills (top: aws 940, gcp 844, go 510, sql 466, git 358), countries led by India 109, Canada 105, Egypt 51, Brazil 51, Cyprus 48. Salary benchmarks: 0, verified correct, because no normalized title has 2 or more jobs with a stated period and salary (the most common case is 1). The page shows "Not enough salary data yet" rather than inventing numbers.

Tests (real MySQL): Pest 235 passed (1247 assertions). New Phase F tests: snapshot counts (countries, workplace, companies, weekly new including expired discoveries), skills demand through the real extraction, salary benchmark rules (min-2-per-title, real min/median/max through the model's salary derivation from stated salary + period text), page rendering, admin compute vs candidate 403, command, guest redirect. Playwright phasef 4 steps (snapshot rendering, mobile fit, admin compute button, guest redirect); screens desktop+mobile no overflow with /market added. Screenshots pF-market.png, pF-market-mobile.png (E2E fixture data, test DB).

Limits
- Snapshots are on demand; no schedule is registered yet (a weekly schedule can be added once the user wants trend lines).
- Salary benchmarks need more salary-stating jobs before they separate titles.
- Skills demand reflects our sources' current mix (all sources are disabled; the 3,689 jobs came from the initial import).

## Phase G: Admin intelligence (2026-12-02)

**Built, tested, and verified against the real database. Every page reads the live system or real tables; no mock data is shown as real.**

Built (all staff-only, second in-component guard after the staff middleware; Livewire::test bypasses route middleware so the component guard is load-bearing)
- System health (/admin/health): live DB round-trip timing, queue pending/reserved/failed from the queue tables, last recorded scheduler run, storage disk free, runtime (PHP/Laravel/env/cache/session/queue driver).
- Queue monitoring (/admin/queue): pending/reserved/failed counts, oldest pending age, pending list with job names, recent batches.
- Scheduler monitoring (/admin/scheduler): the registered schedule (sources:dispatch, jobs:expire, 3 notification digests) against real recorded runs in the new scheduled_task_runs table; failures over 7 days; explicit warning when no run was ever recorded (cron not installed).
- Scheduler run recorder: ScheduledTaskFinished/Failed/Skipped event listeners write scheduled_task_runs on every real run.
- Failed jobs (/admin/failed-jobs): list with exception, retry (queue:retry by UUID) and forget (queue:forget), both audit-logged.
- Source monitoring (/admin/source-health): per-source 14-day runs/successes/failures/rate-limited/fetched/created/rejected from source_health_metrics, plus state, credentials and backoff.
- AI provider monitoring: AI usage page gained a provider-health card (most recent call per provider: outcome, error kind, latency). Cost/token analytics already there from Phase B (per provider/model calls, tokens, latency, estimated cost, unpriced count).
- Platform usage + operational report (/admin/usage): totals (users/candidates, jobs, companies, applications by stage, CVs, notifications, AI calls) and daily series for 14 days (signups, jobs ingested, applications, notifications, AI calls).

Real-database verification (jobhunter, 2026-12-02): migration applied; `php artisan schedule:run` executed for real and two `sources:dispatch` runs were recorded by the listener (status finished, real durations) — proof the recorder works against the real schedule, not a mock.

Tests (real MySQL): Pest 250 passed (1323 assertions). New PhaseG tests (9): event listener records finished+skipped with real duration/exit code; health page measures the real DB and a real queue row, staff-only; queue monitor shows a real pending job; scheduler monitor lists registered schedule + recorded run and warns when empty; failed-job retry and forget with audit-log entries; source health shows real metrics; usage aggregates real rows; AI provider health card. Playwright phaseg 8 steps (403 for candidates on all six pages, real fixture values on each page, mobile fit) + full E2E regression re-run green (jobs-page, admin, phase3, phase4, phaseb, phasec, phased, phaseD2, phasee, phasef, screens). Screenshots pG-*.png (fixture data, test DB).

Limits
- Cron is not installed on this server, so the schedule only runs when someone calls schedule:run manually; the scheduler page says so plainly. Needs the user's server cron entry.
- Failed-job retry re-queues the job payload as-is; a job that failed for a permanent reason will fail again.


**Built and tested. Email currently goes to the log mailer (MAIL_MAILER=log): messages are written to the server log, not delivered, until the user supplies SMTP account details. The settings page says this.**

What exists
- Tables (additive migration 2026_12_02_090000): Laravel `notifications` and `notification_preferences` (per user: digest off/daily/weekly, follow-up reminders on/off, database channel on/off, email channel on/off, last digest time).
- MatchesDigest: top 5 new matches since the last digest (only active jobs; expired are excluded); sends nothing when nothing is new; the cursor prevents resending. FollowUpDue: due/overdue application follow-ups from the Phase C tracker (terminal stages and archived cards excluded).
- Channels per the user's preferences: on-site (database) and email. Users with no preference row get the documented defaults (digest daily, both channels on).
- Pages: /notifications (own list, mark all read, unread highlighted) and /settings/notifications (digest frequency, reminder toggle, channel toggles, email test-mode note). Nav item under Account.
- `notifications:send --kind=daily|weekly|followups|all` plus schedule entries: daily 08:00, weekly Monday 08:00, follow-ups 07:30. The scheduler only fires when cron runs schedule:run on the server.

Tests (real MySQL): Pest 230 passed (1220 assertions). New Phase E tests: defaults, digest selects only new matches of active jobs and does not resend, off means off, channel selection, follow-up rules (due-only, terminal/archived excluded, per-user), real mail template rendering with the real match data, settings save, list isolation between users, mark-all-read, command, guest redirects. Notification::fake is used for behavior tests; the mail template test renders the real MailMessage HTML. Playwright phasee 5 steps (settings + test-mode note, persistence, seeded notification + mark-all-read, mobile fit, guest redirect); screens desktop+mobile no overflow with both new pages; phasec regression 6 steps still pass. Screenshots pE-notif-settings.png, pE-notifications.png (E2E fixture data, test DB).

Limits
- Email is not delivered: MAIL_MAILER=log until the user supplies SMTP details (host, port, username, from address; the password goes in /admin/credentials, never in chat).
- The schedule entries are registered but only run where cron calls schedule:run; on this server that is not yet set up.
- No push or SMS channels. No per-job alerts ("tell me when X appears") yet.
## Phase J - Global Companies Directory (in progress, first slice done)

- Migration 2026_12_03_060000_phaseJ_company_directory applied to real DB: companies += careers_url, ch_number (unique), sec_cik (unique), last_verified_at + filter indexes; new company_source_links provenance table.
- CompanyImporter: dedup ladder (exact attach / identifier conflict review / fuzzy review / create), fills only empty fields, refreshes last_verified_at, bumps provenance, never deletes, never touches job sources (tested).
- SecEdgar service: byCik + byTicker (ticker index cached 24h), contact-bearing UA per SEC fair access. REAL VERIFIED on the dev DB: `companies:import-edgar 320193` created Apple Inc. (#119) from a live fetch; re-run by ticker AAPL attached without duplicating; country derived for US addresses (stateOrCountry CA -> United States, EDGAR omits country on US addresses).
- CompaniesHouse service + command: implemented; NOT Working - needs his free API key (/admin/credentials, source companies_house). Rate-limit doc page moved; re-verify before heavy use.
- Directory UI: /companies filters country/city/sector/size/name + hiring toggle + per-source real counts + not-complete line; company page shows careers URL, registry links, Last verified, honesty line.
- Admin registry import on the company page (SEC EDGAR by CIK/ticker; CH by number; in-component admin guard; honest messaging when the record attaches to a different exact-name company).
- Tests: PhaseJDirectoryTest 17 passed (64 assertions); full Pest 291 passed (1525 assertions). E2E: full regression green - jobs-page 7, admin 8, phase3 14, phase4 10, phaseb 7, phasec 6, phased 6, phaseD2 6, phasee 5, phasef 4, phaseg 8, phasei 5, phasej 4, screens 56 pages no overflow.
- GAFI research note: docs/GAFI_RESEARCH.md (no public API; research-only per his instruction).
- PHASE J CLOSED. Companies House live verification remains Blocked on his free key (documented in PRODUCTION_READINESS).


## PHP requirement lowered to 8.2 (user request, Telegram 52150502 + 52151018, Dec 3)
- composer.json: php ^8.2, laravel/framework ^12.0 (was ^13), spatie/laravel-permission ^6.10, pest ^3 + plugin-laravel ^3 + phpunit ^11; config.platform.php pinned to 8.2.0 so every future dependency resolution stays 8.2-compatible.
- Removed: laravel/pao (dev-only profiler, requires 8.3, unused in app code) and pest-plugin-livewire (unused; tests use the Livewire facade directly).
- App code uses no 8.3-only syntax (checked: no typed class constants, no #[Override], no json_validate).
- CSRF audit test now accepts ValidateCsrfToken (L12) or PreventRequestForgery (L13) - structural assertion only, as before.
- Fixed a latent time-dependent admin e2e assertion (merge-separation check assumed page-1 placement; filler fixtures drift newer as real time passes). Now searches /jobs?q=Fixture+PHP+Developer. NOT a framework regression - verified same data/query, ranks moved by wall-clock.
- Verified: Pest 274/274 (1461 assertions) on MySQL; FULL E2E regression green on Laravel 12: jobs-page 7, admin 8, phase3 14, phase4 10, phaseb 7, phasec 6, phased 6, phaseD2 6, phasee 5, phasef 4, phaseg 8, phasei 5, screens 56 pages.
- Honest caveat: the dev box PHP is 8.3.12; 8.2 compatibility is guaranteed by composer platform pinning + dependency constraints + syntax audit, not by running on a real 8.2 binary (none available here).

## Phase I - Monetisation (plans, subscriptions, invoices) - DONE

- Migration 2026_12_02_140000_phaseI_monetisation: plans, subscriptions, invoices (additive, real DB applied).
- PlanSeeder: free (0cr/3cvs/ATS-AI only), pro (50cr/10cvs/all), premium (200cr/100cvs/all); all price_cents NULL by design - no final prices, no real payments (per user directive).
- App\\Services\\Billing\\Billing: planFor (unseeded-safe unrestricted default), allows, maxCvs, assign (cancels previous, grants monthly credits once), issueInvoice, markPaid, void.
- Enforcement: AiTasks plan-gate before credits; Cvs::saveCv max-CV check.
- UI: admin /admin/plans + /admin/invoices (Livewire), candidate /plan (MyPlan); nav items added.
- Follow-up: candidate /plan now also shows a Compare plans table (all plans with limits) and a Your rights notice; credits labelled trial credits (not real money) - user directive items 2 and 3.
- Tests: PhaseIBillingTest 11 passed; full Pest 274 passed (1461 assertions). E2E phasei 5 steps PASS with comparison/rights assertions. Full E2E regression green: jobs-page 7, admin 8, phase3 14, phase4 10, phaseb 7, phasec 6, phased 6, phaseD2 6, phasee 5, phasef 4, phaseg 8, phasei 5, screens 56 pages no-overflow.

## Phase H: Security and reliability (2026-12-02)

**Audit complete with real evidence; backup and restore verified for real. Full detail in docs/SECURITY_AUDIT.md and docs/PRODUCTION_READINESS.md (Implemented / Tested / Production Verified / Blocked).**

Verified
- RBAC: 16 admin pages walked as guest (denied), candidate (403) and staff (200); every admin component also has an in-component guard.
- Rate limiting: real limiter hits asserted (login 5/min per email+ip); register/search/ai/applications limiters registered; CV download throttled; sources honor 429/Retry-After (Phase 2).
- XSS/CSRF/SQLi: sanitizer allow-list tested with script/onerror/onclick/iframe probes; PreventRequestForgery confirmed in the web group (PHPUnit self-disables CSRF, so this assertion is structural); injection probes on search return a normal page with the jobs table intact.
- CV storage: private disk, random names, owner-only download (404 for others), nosniff, file deleted with the record.
- Isolation: CVs, applications, notifications, job states tested user-vs-user.
- Queue failure recovery: a real queue:work pass on the real database queue fails the probe job into failed_jobs; queue:retry re-queues it.
- Error logging: real file-channel write and read-back. External tracker awaits the user's choice.
- Index audit: information_schema check over 10 hot columns; it caught one wrong assumption (no jobs.source_id column exists; the relation table source_job_records is indexed on both FKs) - the audit list was corrected instead of passing a fake check.
- Backup: scripts/backup.sh (mysqldump --single-transaction, gzipped, backups/ gitignored). Restore verification: the real dump was restored into a separate scratch database; exact count matches on jobs (3,689), companies (118), users, applications, scheduled_task_runs, migrations (26), and a content MD5 over 200 job titles matched. Scratch database dropped afterwards.

Tests (real MySQL): Pest 263 passed (1411 assertions), +13 Phase H tests. Full Playwright regression re-run green (all 11 scripts, screens 56 pages no overflow). No UI was added in this phase, so no new E2E script.

Blocked (needs the user's action): server cron entry, queue worker supervisor, scheduled/off-site backup destination, SMTP, AI keys, external error tracker choice, load test target.

Known dev-only incident: zombie mysqld processes from killed runs twice grabbed the dev socket; cleaned up and mysqld now runs detached. No data impact (counts verified after restart).

## Phase K - Global UX (Arabic RTL, dark mode, accessibility) - DONE (2026-12-03)

- Migration 2026_12_03_080000_phaseK_ux_prefs applied to real DB: users += theme (system default) + locale (en default). Additive only.
- SetUserLocale middleware (web group, after SecurityHeaders): per-request locale from the logged-in user; guests stay on app.locale.
- Layout: <html> carries lang + dir (rtl when Arabic) + data-theme from the user; skip-to-content link; aria-current=page on the active nav item; nav labels translated via __().
- Dark theme in public/css/app.css: full palette overrides under [data-theme=dark] and under prefers-color-scheme for data-theme=system; new --control-bg/--control-bg-hover variables so buttons, tabs and pagination follow the theme (hardcoded white backgrounds removed after visual review caught washed-out controls).
- RTL: [dir=rtl] physical-property fixes (padding-inline-start, facts grid); flex layouts mirror automatically; verified no horizontal overflow on desktop and 390px mobile.
- Accessibility: :focus-visible ring, prefers-reduced-motion block, aria labels on nav/toggles, roles on status messages.
- New page /settings/appearance (Livewire UxPrefs, in nav under Account): theme light/dark/system + language English/Arabic, saved to the user row, validated.
- lang/ar.json: nav, account and appearance strings in Arabic. KNOWN LIMIT: chrome only - page body copy is still English; full Arabic content translation is a separate effort.
- Tests: PhaseKUxTest 9 passed (37 assertions): columns+defaults, save+validation, RTL/Arabic chrome, LTR default, theme attribute, dark palette CSS, a11y basics, ar.json validity. Full Pest 300 passed (1563 assertions).
- E2E: new phasek part 5 steps (appearance page + nav link; dark applies and persists with computed background rgb(14,18,32); Arabic RTL translated nav + no overflow desktop/mobile; skip link first tab stop + single aria-current; dark+RTL combined) - then full regression re-run green: 95 PASS lines across 15 parts + screens 56 pages zero overflow.
- PHASE K CLOSED.

## Phase L - Saved-search job alerts (user-approved proposal 1) - DONE (2026-12-03)

- Migration 2026_12_03_090000_phaseL_saved_searches applied to real DB: saved_searches (user_id FK, name, filters json, frequency off/daily/weekly, last_sent_at watermark). Additive only.
- Jobs page: "Save this search" form (name + frequency) stores the current filter set (the same raw input JobSearch sanitizes). Cap of 10 saved searches per user with an honest limit message.
- /saved-searches page (nav > Saved searches): lists only the owner's searches, human filter summary, per-search frequency buttons (aria-pressed), delete (the user's own row only), View-results link back to /jobs with the filters in the query string.
- Alerts: NotificationCenter::sendSavedSearchAlerts(daily|weekly) - for each search of that frequency, jobs created after last_sent_at (fallback: search creation) matching its filters via the real JobSearch; nothing new -> no notification, watermark still advances. Skips inactive users. SavedSearchAlert notification on the user's chosen channels (database + mail per NotificationPreference), subject "N new jobs match NAME", link to the filtered /jobs page.
- Delivery: notifications:send --kind=alerts-daily (daily 08:10) and --kind=alerts-weekly (Mon 08:10) registered in the scheduler; --kind=all includes them. NOTE: like the other schedules, they only fire once he adds the server cron entry (his action list).
- Notifications page renders the saved_search_alert kind (count, job lines, link to matching jobs).
- Arabic: new strings added to lang/ar.json (saved searches, alert frequency, off/daily/weekly, etc.).
- Tests: PhaseLSavedSearchTest 8 passed (42 assertions): isolation, save+validation, per-user cap, owner-only list/update/delete (404 on others' rows), matching + watermark + frequency gating, inactive-user skip, notifications page rendering, URL/summary builders. Full Pest 308 passed (1605 assertions).
- E2E: new phasel part 5 steps - save from /jobs with a country filter; management page shows it with summary and filter-carrying link; a freshly ingested fixture job (new e2e:new-job support command, test-DB-guarded like e2e:seed, real ingestor) triggers `notifications:send --kind=alerts-daily` -> "1 searches alerted" -> the queued notification is processed by the real queue worker and renders on /notifications; a re-run sends 0 (watermark); frequency change (aria-pressed) + delete + empty state. Full E2E regression re-run green.
- PHASE L CLOSED.

## Phase M - Application follow-up reminders (user-approved proposal 2) - DONE (2026-12-03)

Already present before this phase (honest baseline): manual next_action/next_action_at per application and the daily FollowUpDue notification for due items. This phase extends it:
- ApplicationTracker::suggest(stage): stage-based cadence - applied +7d "Follow up on your application", screening +5d, interview +2d "Send a thank-you note and follow up", offer +3d; nothing for wishlist/hired/rejected/withdrawn.
- Applications board: "Suggest" button in the detail editor fills next step + due date (the user still saves explicitly - nothing is written until Save); "+1w" snooze on cards with a follow-up (keeps the action text, defaults to "Follow up", logs the update event); "No follow-up scheduled" hint on cards in active stages untouched for 7+ days.
- FollowUpDue notification gains a "stale" section: active-stage applications (applied/screening/interview/offer) with no next step scheduled and untouched for 7+ days (up to 5), so the daily reminder also nudges about applications quietly going cold. Backward compatible (optional param).
- Notifications page renders the stale section. Arabic translations added.
- Tests: PhaseMFollowUpTest 5 passed (19 assertions): suggest rules per stage, suggest-does-not-save-until-Save, snooze ownership (404 for others) + text preserved + default text, stale detection rules (age, active stages only, wishlist excluded), notifications page rendering. Adjacent suites re-run green (Phase E notifications, Phase C applications). Full Pest 314 passed (1626 assertions).
  Note: one earlier full-suite attempt had a single transient failure that did not reproduce in three consecutive full runs; not captured before it cleared, watching for recurrence.
- E2E: new phasem part 3 steps - add an application through the real form; Suggest fills the editor from the stage and Save persists; the card shows the follow-up and +1w snooze confirms. Full E2E regression re-run green.
- PHASE M CLOSED. Nothing here contacts employers; the tracker only records what the user did.

## Phase N - Company watchlists (user-approved proposal 3) - DONE (2026-12-03)

- Migration 2026_12_03_100000_phaseN_company_watches applied to real DB: company_watches (user_id + company_id unique pair, last_sent_at watermark). Additive only.
- Company page: "Watch this company" / "Watching" toggle (aria-pressed, one row per user-company pair).
- Companies directory: new "Watching" tab listing only the companies the logged-in user watches.
- Alerts: NotificationCenter::sendCompanyWatchAlerts - one notification per user listing new active jobs at watched companies created after each watch's watermark (fallback: when the watch was created); nothing new -> no notification; inactive users skipped; expired jobs never alerted. CompanyWatchAlert on the user's chosen channels, subject "N new jobs at companies you watch", links to the Watching tab.
- Delivery: notifications:send --kind=watch-alerts, scheduled daily 08:20 (fires once he adds the server cron entry, same as all schedules).
- Notifications page renders the company_watch_alert kind. Arabic translations added.
- Tests: PhaseNWatchTest 6 passed (17 assertions): isolation, toggle on/off, Watching tab owner-scoping, alert matching (watched only, active jobs only, per-user grouping) + watermark dedupe, inactive-user skip, notifications rendering. Full Pest 320 passed (1643 assertions).
- E2E: new phasen part 4 steps - watch from the company page; Watching tab lists it; a fresh fixture job at that company (e2e:new-job now takes a company argument, test-DB guarded, real ingestor) triggers watch-alerts ("1 users alerted") and renders on /notifications via the real queue worker; re-run sends 0 and unwatch resets the toggle. Full E2E regression re-run green.
- PHASE N CLOSED.

## Phase Q - Fresh-install data path (2026-12-03)

Why: a fresh install showed no jobs at all. Migrations and seeders create schema only; the dev database held 3,689 jobs because importers had been run against it, and the SQL dump is not part of the repo. Nothing was broken in the ingestors: the path from "empty database" to "real jobs" was simply undocumented and had two gaps.

What was wrong, precisely:
- DatabaseSeeder did not call SourceSeeder or PlanSeeder, so a fresh install had zero source rows: `boards:import-approved` would fail on `Source::firstOrFail()` and the admin Sources page was empty.
- `.env.example` pointed at SQLite, which cannot run this schema (FULLTEXT indexes).
- No command ran the keyless sources end to end, and the Jobs page said "No active jobs match." on a brand new install, which reads like a filter problem instead of an empty catalogue.
- Nothing told the operator which sources work without a key.

What changed:
- `jobs:first-import` (new): seeds the source rows and plan catalogue if missing, stores the approved board list, fetches Remote OK and Remotive once each, syncs the first N approved Greenhouse/Lever boards with a gap between requests, prints one row per source/board (outcome, fetched, new, merged, updated, rejected, failed), and marks a source `working` only where a real fetch wrote rows. Options: `--boards=N` (default 8), `--gap=5`, `--skip-aggregators`, `--dry-run`. On demand only: schedules nothing, enables nothing, calls no provider twice.
- DatabaseSeeder now seeds SourceSeeder and PlanSeeder. Sources still arrive disabled.
- Jobs page: a new full-width empty state. Staff see "No jobs in the catalogue yet" with the exact command; candidates see that an administrator has to import. Filters and the save-search form are hidden while the catalogue is empty, and the ordinary "No active jobs match." only appears when the catalogue has jobs but the filter matches none.
- Admin Sources page: a first-run callout until a source has a real success, listing the keyless sources and naming the keyed ones (USAJOBS, Jooble) and the approval-gated ones (Adzuna, EURES).
- `.env.example`: MySQL defaults instead of SQLite, plus SUPER_ADMIN_EMAIL/PASSWORD/NAME (the first super admin is still created only from the environment).
- `composer run setup` now runs `migrate --seed --force`.
- `scripts/fresh-install-check.sh` (new): prepare | import | all | drop against a throwaway database (`jobhunter_fresh`), refusing to touch `jobhunter` or `jobhunter_test`.
- `INSTALL.md` (new in the repo): requirements, database, env, the one-command import, per-source key table, queue/cron notes, troubleshooting, test database.

Real verification (not a mock):
- Throwaway database `jobhunter_fresh`, created empty, `migrate --seed --force`, then `jobs:first-import` against the live providers: Remote OK 100 fetched/100 new, Remotive 15/14 new + 1 merged, careem 9, tamara 36, bybit 157 (152 new, 5 merged), scaleai 163, Yassir 119 (112 new, 7 merged), soum 29, strategicgears 6, global-cxm 18 - every outcome `success`, 0 rejected, 0 failed. Catalogue afterwards: 639 active jobs, all from real HTTP fetches.
- Browser check on that same empty database: /jobs showed the new empty state with `php artisan jobs:first-import`; after the real import the same page showed 639 jobs. /admin/sources showed the first-run callout before the import and the per-source table after.
- Screenshots: /downloads/fresh-before-jobs.png, /downloads/fresh-before-sources.png, /downloads/fresh-after-jobs.png, /downloads/fresh-after-sources.png.
- Tests: tests/Feature/FirstImportTest.php 9 passed (30 assertions): seeding, keyless import, dry run calls nothing, second run does not duplicate, board sync marks the source working only after rows land, staff empty state, candidate empty state, filtered-empty state, admin first-run hint. Full Pest 341 passed (1741 assertions).
- The dev database `jobhunter` was not touched (the dump path still applies); `jobhunter_fresh` is kept as the verified empty-then-imported example and can be dropped at any time.

Limits, stated plainly: the 8 boards are the first eight approved rows; the full list is 24. Scheduled discovery is still off until an admin enables a source. USAJOBS, Jooble, Adzuna and EURES are still blocked exactly as before (keys / provider approval). SMTP, cron and the queue worker remain his action items, and none of them is needed for this import.

## Phase R1 - Design system foundation (2026-12-03, in progress)

The user supplied a reference design (Telegram 55477727) and made the indigo palette the system-wide direction (55480376): dark navy sidebar, indigo primary, soft lavender surfaces, green/amber/red state accents.

Done in this slice:
- `public/css/app.css` rewritten as a token system: every colour, radius, shadow, ring and motion value is a CSS variable; light + dark + system themes; RTL adjustments; reduced-motion block; entrance motion only when the OS allows it.
- Palette extracted from the reference: sidebar #13132F / #1E1E45, primary #6C4CF1, primary hover #5836DE, lavender surface #EEE9FF, page #F6F6FC, ink #15182E, muted #6B7089, line #E6E6F2; state green/amber/red kept semantic. Dark theme uses indigo #8C74FF on #0C0C1A.
- Component polish across existing class names (sidebar, cards, buttons, chips, tabs, filters, tables, pagination, job cards with a hover lift and a gradient edge), so every page inherits the new system without markup rewrites.
- Real bug found and fixed while checking the Jobs page: the save-search `<form>` was never closed, so the job grid and everything below rendered inside that grid form. That is why the empty state and job cards looked broken in earlier screenshots.
- Verified: Jobs page with 639 real jobs at 0 horizontal overflow in light, dark, RTL and 390px mobile.

Still to do in Phase R (next slices): hero header + real SVG illustration, top search bar with Ctrl+K, stat cards from real counts only (hidden when the data is absent), functional "Run Import" button for super admins, sidebar "Upgrade to Premium" card, notification badge from real unread counts, one open-license icon set, then the same treatment on landing, job detail, dashboard, companies and profile.

## Phase R2 - Jobs page to the mockup (2026-12-03)

- Hero section with a hand-drawn SVG illustration (resources/views/partials/hero-jobs.blade.php, no third-party asset, no licence question).
- Quick search bar at the top of the page with a Ctrl/Cmd+K focus shortcut, bound to the same `q` filter as the main search.
- Stat cards driven by real counts only: active jobs, companies, the user's own match rows, and users for staff. A card is not rendered when its count is 0 - no placeholder numbers.
- Functional "Run import" button for super admins on an empty catalogue: runs `jobs:first-import --boards=0` (Remote OK + Remotive, real fetch, seconds not minutes), reports how many real jobs landed, and refuses to run again once the catalogue has jobs or for any non-super-admin (403).
- Sidebar plan card (real plan name from Billing::planFor, links to /my-plan) replacing the static upgrade banner.
- New icon paths (search, bell, plus) in the single icon component; no icon font, no external icon dependency.
- Tests: JobsPageDesignTest 5 passed (17 assertions): stats from real counts, all stats hidden with no data, import button staff-only + really creates jobs, no second import, hero/search/Ctrl+K present. Full Pest 346 passed (1758 assertions).
- Verified on the real 639-job database: light and dark, 0 horizontal overflow, computed palette read from the page (sidebar #13132F, primary #6C4CF1, dark #8C74FF).

Still open in Phase R: job detail redesign, skeletons, notification badge from real unread counts, sidebar icons audit, then landing, dashboard, companies, profile.

Roadmap order changed by the user (9:43pm): the company/employer platform moves up to right after the application pipeline and before payments.

### Phase R2 follow-up (dark form controls, pinned plan card)
- Dark theme form controls moved from the leftover green-grey (#101C1A / #1A2A27 / #2C3F39) to the indigo-navy family: control background #1A1A33, hover #232345, inputs #12122A with #2E2E4E borders, chips #1E1E3A. Light controls are pure white now instead of the old cream.
- Sidebar plan card and user block wrapped in `.sidebar-foot` (margin-top:auto + sticky bottom), so the plan card is visible without scrolling the sidebar.
- Verified with computed styles from the live page: dark input background rgb(18,18,42), select rgb(18,18,42), chip rgb(30,30,58), plan card in view at 871px viewport height, 0 horizontal overflow.

## Phase R3 - Job detail page to the mockup (2026-12-03)

- `resources/views/livewire/candidate/job-detail.blade.php` rebuilt: head card with the title, company, place, workplace/level badges and the primary "View original posting" button, then Save / Favorite / Mark as applied / Track in my applications as secondary buttons with the "nothing is submitted for you" line under them.
- Two-column body: main column (About this role with the sanitised description, "Where this job was found" with one row per source record and the merged-source note, "More at this company" with up to 4 other active jobs), sticky aside (Job facts definition list: published, first seen, last seen, workplace, job type, level, country/city, salary, remote eligibility, completeness, quality, last verified; then Career tools).
- New data on the page, from real queries only: `match` (the user's own JobMatch row and its score) and `similar` (other active jobs at the same company). No invented numbers; a missing match or salary renders "Not stated" / nothing.
- Every existing test hook kept: expired-note, published, salary, salary-usd, eligibility, completeness, quality, verified, sources + data-source-record, track-app, track-message, tailor-for-job, ai-tools, description, data-action=saved/favorite/applied.
- One E2E assertion relaxed to `/Published/i`: the fact labels are uppercase by CSS (`text-transform: uppercase`), so the rendered text reads PUBLISHED. The check still proves the published date is on the page.
- Tests: full Pest 349 passed (1771 assertions). Phase 3 browser E2E 14/14 steps passed, including the detail page (source, dates, original link, safe description, merged sources) and the saved/favorite/applied buttons.
- Verified on the real 3,682-job database (jobhunter_fresh): computed styles read from the live page - primary button rgb(108,76,241) light / rgb(140,116,255) dark, card background rgb(255,255,255) light / rgb(22,23,43) dark, body rgb(246,246,252) / rgb(12,12,26), aside position sticky on desktop and static under 900px, grid 729px + 360px, 0 horizontal overflow at 1440px and at 390px.
- Screenshots: /downloads/r3-detail-light.png, r3-detail-dark.png, r3-detail-light-full.png, r3-detail-mobile.png (from the committed build, job 3674 - Staff Machine Learning Engineer at Spotify, a real Lever row).

Still open in Phase R: loading skeletons, notification badge from real unread counts, sidebar icon audit, then landing, dashboard, companies and profile.

## Phase R4 - Public landing page (2026-12-03)

- `/` was a bare sign-in card; it is now a real landing page (`resources/views/welcome.blade.php`, route closure in `routes/web.php`): sticky nav with sign in / create account, hero headline and lead, search bar that submits to `/jobs`, live stat strip, "How it works" (3 steps), "Recently published" (6 real active postings with company, place, workplace and published date), "Where the jobs come from" and a closing CTA.
- Every number on the page comes from the database: active jobs, companies, and the sources that actually produced stored postings (a source merely configured but empty is not listed). When the catalogue is empty the whole stat strip and the latest list are not rendered, and the sources section says no posting has been collected yet. No marketing figures anywhere.
- The copy states plainly that applications happen on the employer site and that nothing is submitted for the user.
- Fixed while checking pixels: the "system" theme dark rules were applied to light mode too (data-theme="system" is the default for guests), which turned the page background and the CTA banner navy in light mode with dark-on-dark text. The system-theme dark rules now sit inside `@media (prefers-color-scheme: dark)`.
- Tests: LandingPageTest 6 passed (28 assertions) - real counts, expired jobs excluded, stats and latest hidden when empty, sources only from real source records, disabled sources never shown, search posts to /jobs, signed-in users get the dashboard link, security headers still sent. Full Pest 355 passed (1799 assertions).
- Verified from the committed build against the real 3,682-job database: light rgb(246,246,252) body / rgb(255,255,255) cards / rgb(108,76,241) primary, dark rgb(12,12,26) body / rgb(22,23,43) cards / rgb(140,116,255) primary, stat strip reading 3,682 live jobs, 122 companies, 4 job sources, 6 real job cards, 4 source cards, 0 horizontal overflow at 1440px and at 390px.
- Screenshots: /downloads/r4-landing-light.png, r4-landing-light-full.png, r4-landing-dark.png, r4-landing-mobile.png.

Still open in Phase R: loading skeletons, notification badge from real unread counts, then dashboard, companies and profile pages.

## Phase R5 - Real notification badge (2026-12-03)

- The sidebar has a Notifications link with a badge showing the signed-in user's real unread count (`unreadNotifications()->count()`), capped at 99+. No badge when nothing is unread, and another user's notifications never count towards it.
- The old "Notifications" account item (which was the notification *settings* page) is relabelled "Notification settings" so two different pages no longer share one name.
- Sidebar footer fix: the pinned plan/user block now has a solid background and a top shadow, so scrolled nav content no longer shows through it.
- Tests: NotificationBadgeTest 4 passed (15 assertions). Full Pest 359 passed (1814 assertions).
- Verified on the real database with 3 unread rows for the admin: badge reads "3", badge background rgb(108,76,241), link points at /notifications, 0 horizontal overflow, and the dark theme keeps the same indigo badge.

Next: loading skeletons, then the dashboard redesign.

## Phase R6 - Dashboard (2026-12-03)

- The dashboard is now a real workspace page: "Welcome back" header with Browse jobs / Applications actions, a four-card stat strip (pipeline size with how many are active, scored matches, saved jobs, unread alerts), then the existing profile / CV / analysis cards and the sections for recent applications, recommended jobs, missing skills, CV versions and analysis history.
- New section: Recent applications, reading the user's own pipeline rows (title, company, stage chip) and linking to the job and to /applications. Empty accounts get "Nothing in the pipeline yet" instead of a blank card.
- All counts are per-user queries: another user's applications, saved jobs and matches are never counted. Zero is shown as 0 with a plain explanation, never hidden or replaced with a placeholder.
- Every previous test hook kept (dash-cvs, dash-analysis, dash-matches, dash-missing, dash-versions, dash-history) plus dash-profile, dash-applications and the four dash-stat-* hooks.
- Tests: DashboardTest 4 passed (21 assertions) - own-user isolation, zero state, all sections present for an empty account, auth required. Full Pest 363 passed (1835 assertions).
- Verified on the real database (admin account, 0 applications, 3 unread): stat strip reads 0 / 0 / 0 / 3, sections render their empty states, 0 horizontal overflow, light and dark both use the indigo palette.
- Screenshot: /downloads/r6-dashboard.png (light), r6-dashboard-dark.png.

Next in Phase R: loading skeletons, then the companies and profile pages.

## Phase R7 - Companies directory (2026-12-03)

- The companies directory now uses the same design system as jobs: page header, the honesty note about incomplete coverage, a segmented tab control (Currently hiring / All companies / Watching), a five-field filter panel (search, country, city, sector, size), a real result count, and a card grid.
- Each card shows the company initial, name, country/city, a real open-job count (green when hiring, "not currently hiring" when not), the provenance chips (Wikidata, GLEIF, Companies House, SEC EDGAR, discovered-via) and links to the company page, website and careers page.
- Every previous test hook kept: coverage-note, coverage-counts, company-tabs, tab-hiring, tab-all, tab-watching, filter-country, filter-size, company-list, and the article/h3 markup the E2E reads.
- Tests: full Pest 363 passed (1835 assertions); phase J browser E2E 4/4 steps passed (coverage note and real source counts, registry company with source badge and not-hiring marker, filters, company page).
- Verified on the real database: 104 hiring companies listed of 122 total, 3-column grid at 1440px and 1 column at 390px, active tab rgb(108,76,241) light / rgb(140,116,255) dark, card background rgb(255,255,255) / rgb(22,23,43), 0 horizontal overflow at both widths.
- Screenshots: /downloads/r7-companies-light.png, r7-companies-light-full.png, r7-companies-dark.png, r7-companies-mobile.png.

Next in Phase R: profile page, then loading skeletons.

## Phase R8 - Profile page (2026-12-03)

- The profile form is now two columns: a sticky summary card (initial, name, headline, completion bar with the real percentage, and counts of skills, experience entries, education and certifications) and the form itself, with each section as its own card under a clear heading.
- The summary numbers come from the same state the form edits, so they update as the user types and saves; nothing is estimated. A new account reads 0% with 0 counts rather than a placeholder.
- Privacy line added to the summary: the profile is used for match scoring and eligibility checks, and it is included in the data export.
- Fixed while checking pixels: the section legends rendered on the card border instead of inside it; they are now positioned inside the card heading area.
- Every input, label and wire:model is unchanged, so nothing that depended on the form broke.
- Tests: CandidateProfileTest 8 passed (38 assertions); full Pest 363 passed (1835 assertions).
- Verified on the real database: 300px + 791px two-column layout at 1440px collapsing to one column at 390px, cards rgb(255,255,255) light / rgb(22,23,43) dark, 0 horizontal overflow at both widths.
- Screenshots: /downloads/r8-profile-light.png, r8-profile-light-full.png, r8-profile-dark.png, r8-profile-mobile.png.

Phase R remaining: loading skeletons. Then the company/employer platform.

## Phase T: employer platform (Dec 4, 2026)

- Migration `2026_12_04_090000_phaseT_employer_platform` (additive only): companies +owner_user_id/about/logo_path/verified_at/claimed_at, jobs +posted_by_user_id, new employer_members (company_id, user_id, role, unique pair). No existing rows touched.
- EmployerAccess service: a user's company comes from employer_members or owner_user_id; canManage = owner, member, or staff.
- Livewire Employer area under /employer (auth + active + verified): Dashboard (create company, refuses duplicate normalized_name instead of silently attaching to a directory company), Jobs (post with required application_url, HtmlSanitizer-cleaned description, posted_by_user_id recorded, open/close scoped to own company), CompanyProfile (edit own about/website, 403 otherwise), Applicants (read-only list of candidates tracking own postings).
- Nav: Employer item in the main menu.
- Tests: EmployerPlatformTest 9 passed (40 assertions) covering ownership, duplicate refusal, validation, XSS stripping, isolation between companies, 403s. Full Pest 372 passed (1875 assertions). Full Playwright suite green end to end (phasek's dark-background assertion was stale since Phase R1's indigo tokens; updated rgb(14,18,32) -> rgb(12,12,26), a test fix, not a palette change).
- Verified on jobhunter_fresh with a real seeded employer (Nile Robotics): dashboard renders real counts (1 live posting, 1 candidate) and an honest "Verified: No - staff have not verified this company yet" state; light rgb(246,246,252) / dark rgb(12,12,26); 0 horizontal overflow desktop and 390px mobile.
- Screenshots: /downloads/t1-employer-dash-light.png, t1-employer-dash-dark.png, t1-employer-jobs-light.png, t1-employer-candidates-light.png, t1-employer-mobile.png.

Next per roadmap: LinkedIn-style public profile (P3), then social/connections.

## Phase P3: LinkedIn-style public profile (Dec 4, 2026)

- Migration `2026_12_04_100000_phaseP3_public_profile` (additive only): users +profile_slug (unique, nullable) +profile_public (default false) +profile_about +avatar_path +cover_path, and a new `candidate_projects` table. Experience, education and certification sections reuse the existing candidate_experiences, candidate_educations and certifications tables, so there is one copy of that data, not two.
- The profile editor at /profile gains a Public profile card (visibility toggle, editable link slug, about text, photo and cover upload) and a Projects section. The toggle updates live so the state is visible before saving.
- Slugs are generated from the name on first use and kept unique (`sara-ali`, `sara-ali-2`); a user can choose their own (lowercase letters, digits, dashes; 3-60 chars) and the unique rule ignores their own row. A lost race falls back to a random suffix.
- Public page `/p/{slug}` (no auth, throttle 120/min): cover, avatar, name, headline, location, member-since, links, about, experience, education, projects, certifications, skills, languages. Empty sections are not rendered.
- Privacy: the page only loads users with profile_public = true, so a private or unknown slug is a plain 404 (not a 403 that would confirm the slug exists). Email, phone, salary, visa status and work authorization never reach the view. Only http/https URLs become links, checked again at render time, so a stored `javascript:` or `data:` value cannot become clickable. All text is escaped; descriptions use nl2br(e(...)). The page is marked noindex, nofollow: the owner opted into sharing a link, not into being indexed. Turning the toggle off kills the link immediately.
- Audit: a visibility change writes a `profile.visibility_changed` audit row.
- Tests: PhaseP3PublicProfileTest 14 passed (all in MySQL jobhunter_test): private by default, publish/unpublish, slug uniqueness and validation, XSS escaping, javascript:/data: link refusal, project ordering, cross-user isolation, upload storage and replacement cleanup, non-image and oversized rejection, owner preview notice, noindex, empty-section hiding. Full Pest 386 passed (1975 assertions).
- Browser E2E: new `e2e/phasep3.e2e.mjs` in the suite, 9 steps passed (editor state, public page for a signed-out visitor with private values absent, private 404, toggle off/on round trip, chosen slug with the old one dead, 390px overflow, dark mode on both pages, no page errors). phasek UX suite re-run green (5 steps) as a CSS regression check.
- Verified on pixels from the test build: light rgb(246,246,252) / dark rgb(12,12,26), card rgb(255,255,255) / rgb(22,23,43), 0 horizontal overflow at 1440px and 390px. Fixed while checking: the name and headline sat on top of the cover gradient (they now start below it).
- Screenshots: /downloads/p3-profile-light.png, p3-profile-dark.png, p3-profile-mobile.png, p3-public-light.png, p3-public-dark.png, p3-public-mobile.png, p3-public-slug.png.

Honest limits of this phase:
- Images are stored on the local `public` disk (`storage/app/public/avatars|covers/{user_id}`), not on a managed media service; there is no CDN and no image resizing. `php artisan storage:link` is required on a new install (added to INSTALL.md). The media storage destination is still an open question for the user.
- This PHP build has GD without JPEG/WebP support, so server-side thumbnails are not possible yet; uploads are stored as-is with a 2 MB photo / 4 MB cover cap. Nothing breaks, but a large photo is served at full size.
- No profile view counter, no follower counts, and no contact form on the public page: a number that does not come from a real table is not shown.

Next per roadmap: social/connections (feed, connections vs followers), then OTP.

## Phase C1: LinkedIn-style company page (Dec 4, 2026)

- Migration `2026_12_04_120000_phaseC1_company_page` (additive only): companies +tagline +specialties (json) +cover_path, plus an index on candidate_experiences.company. No rows deleted or rewritten.
- `/companies/{id}` is now a real company page: cover, logo (or the name's initial), name, verified badge only when `verified_at` is set, tagline, industry / size / HQ / founded, website, and an action row with Follow, Visit website and More. Follower counts come from the `company_watches` table, so a new company honestly reads 0.
- Tabs: Home (overview text, three real stats - open jobs, followers here, people who list the company - latest openings and a short people list), About (description, legal name, industry, size, HQ, founded, website, careers, registration status, specialties), Jobs (the existing job cards for that company, active only), People (users whose public profile lists the company, with an empty state that explains why it is empty).
- Right rail: company facts (unknown values are labelled unknown, not blank) and similar companies by industry, each with its real open-job count.
- Provenance moved to a footer that shows on every tab: Wikidata / GLEIF / Companies House / SEC EDGAR CIK / SIREN / Bronnoysund / YTJ links, "Last verified" when a timestamp exists, and the line that the registry page is the authoritative record. Admin lookup and registry-import buttons stay admin-only.
- `/companies` cards now show the logo, tagline and job count; the directory is unchanged otherwise.
- Employer side: CompanyProfile gains tagline, specialties, founded year, logo and cover upload with remove, all scoped to the employer's own company (403 otherwise). A saved company shows a confirmation with the new values.
- Enrichment from public registries (`php artisan companies:enrich --source=wikidata`), run against the real `jobhunter` database in rate-limited batches:
  - Before: 122 companies, 7 with country, 6 with industry, 1 with size, 4 with website, 0 with founded year.
  - After: 11 country (+4), 9 industry (+3), 3 size (+2), 9 website (+5), 9 founded (+9). 13 of 122 companies have at least one real enriched field; 109 still have no country, 113 no industry, 119 no size.
  - The low hit rate is honest: most of these companies are small or regional and have no Wikidata entity, so the lookup returns no_match (7 in the run so far) or needs_review (14, a candidate entity that did not match confidently enough to write). Nothing is written on a weak match.
  - Top companies by open jobs after enrichment: Databricks (871 jobs, United States, software, 4,000), MongoDB (400, US), Datadog (371, United States, IT performance management), Coinbase (240, United States, 1,123), GitLab (239, United States), Scale AI (159, United States, 900), Bybit (154, United Arab Emirates, cryptocurrency). Palantir (299) and Yassir (113) are still unknown on all three fields.
  - Wikidata rate-limits (HTTP 429 + Retry-After); the runner backs off and stops rather than hammering it. Enrichment is manual/admin-triggered; no scheduled job calls it.
- Tests: CompanyPageTest 12 passed (45 assertions) - tabs, follow/unfollow with real counts, people listing only public profiles, similar companies, 403 isolation for employer edits, admin buttons hidden from candidates, provenance and honesty lines. Full Pest 421 passed (2091 assertions).
- Browser E2E (`e2e/batch1.e2e.mjs`, 9 steps): header and real facts, tab switching, follow updating the count, responsive + dark tokens, then feed and OTP steps in the same run.
- Screenshots: /downloads/b1-company-light.png, b1-company-dark.png, b1-company-mobile.png.

Honest limits of this phase:
- No Posts tab: there is no company posting entity yet. The roadmap's company posts need an author type on posts, so the tab is not there rather than showing placeholder cards.
- No follower avatars, no employee count from LinkedIn, no "similar companies" beyond the industry match, no company reviews.
- Country values are not normalized: a few rows carry "US" where the registry wrote "United States". Cosmetic, but the directory filter reads both.
- Enrichment only covers Wikidata today; GLEIF and the national registries are wired for single lookups but were not batch-run.

## Phase S: social feed and connections (Dec 4, 2026)

- Migration `2026_12_04_110000_phaseS_social` (additive only): connections (requester/addressee/status, unique pair), follows, posts, post_comments, post_reactions.
- `/feed`: write a post (text, optional visibility = anyone / connections only), like/unlike, comment, delete your own post or comment. The feed shows your own posts plus posts from people you are connected to, plus public posts; a connections-only post is invisible to a stranger, which the tests and the browser run both check.
- `/connections`: incoming requests (accept / decline), outgoing pending requests, your connections, and people you can connect to. Counts are real table counts; an empty state says so instead of inventing suggestions.
- Follow is separate from connecting: following a company is the existing company watch, following a person is a row in `follows`.
- Every post, comment and reaction is authorized: you can only delete what you authored, and a blocked/unknown user id cannot be acted on.
- Tests: SocialFeedTest 12 passed (41 assertions) - post creation and validation, visibility isolation, like toggle idempotence, comment authorship, delete authorization, connection request/accept/decline flow, duplicate request refusal, self-connection refusal.
- Browser E2E steps 5-7 of batch1: post, like and comment; a connections-only post hidden from a stranger; connect + accept, then the post becomes visible.
- Screenshot: /downloads/b1-feed-light.png.

Honest limits of this phase:
- No media in posts, no editing a post after publishing, no notifications for likes/comments yet (the notification table exists but the social events are not wired to it), no pagination beyond the first page, no hashtags or mentions.
- Blocking a user is not implemented; "blocked" above means a user id that does not exist.

## Phase O: email OTP second factor (Dec 4, 2026)

- Migration `2026_12_04_130000_phaseO_otp` (additive only): users +login_otp_enabled (default false), new `otp_codes` table (user, hashed code, purpose, expires_at, consumed_at, attempts).
- `OtpService` issues a 6-digit code, stores only its hash, expires it after 10 minutes, allows 5 attempts, and burns it on use. Codes are compared with `Hash::check`, never in plain text.
- Login flow: when `login_otp_enabled` is on, a correct password does not create a session; it redirects to `/login/otp`, where the code is required. Wrong, expired and reused codes all fail with the same message.
- The code is sent by email through the existing mailer (`LoginOtpCode` notification). Nothing is sent when mail is not configured; the page says so rather than pretending a code went out.
- Security page: a toggle to turn the second factor on or off, with the honest note that it needs working email delivery.
- Tests: OtpLoginTest 11 passed (30 assertions) - password alone does not authenticate, correct code does, wrong code does not, expiry, attempt limit, single use, toggle on/off, codes are hashed at rest, another user's code does not work.
- Browser E2E step 8 of batch1: with OTP on, a correct password lands on the code page and the page asks for the 6-digit code. The browser run stops there; entering a real code end to end is covered by the Pest tests, not by a browser step.
- Screenshot: /downloads/b1-otp-light.png.

Honest limits of this phase:
- Email only. There is no SMS provider connected, so SMS OTP is not offered; the user still has to choose one.
- No recovery codes and no "remember this device". A user who loses access to their email has no self-service way back in.
- Real delivery depends on SMTP, which is still unconfigured in this environment: the tests use the array mailer, and no code has been delivered to a real inbox yet. That is the first thing to check once SMTP details arrive.

## Phase N1: in-app notifications for social activity (Dec 4, 2026)

- Migration `2026_12_04_140000_phaseN1_social_notifications` (additive only): notification_preferences +social_activity (default true).
- Two new notifications, both in-app only: `PostActivity` (someone liked or commented on your post, with the actor's display name and a 120-character excerpt) and `ConnectionActivity` (a request arrived, or a request you sent was accepted).
- Wired where the events actually happen: liking a post, commenting on a post, sending a connection request, accepting one. Liking your own post, commenting on your own post, and un-liking send nothing; unliking never produces a second notification.
- The Notifications page renders both kinds with the actor, the action and a link, and only shows the signed-in user's own rows. The notification settings page gains a "Likes, comments and connection requests" switch that saves with the rest of the preferences.
- Nothing is emailed: the email channel is deliberately not used for social activity, so no claim is made about delivery that SMTP cannot support yet.
- Tests: SocialNotificationsTest 7 passed (25 assertions) - like notifies once, unlike does not, comment notifies with an excerpt, own-post activity is silent, request notifies the addressee, accept notifies the requester, preference off sends nothing, preference saves, page renders for the right user only. Full Pest 428 passed (2116 assertions).

## Phase C2: company posts (Dec 4, 2026)

- Migration `2026_12_04_150000_phaseC2_company_posts` (additive only): posts +company_id (nullable, null on company delete) and an index on (company_id, created_at).
- The employer company page gains a Posts card: write a post as the company (required, 3000 characters max), see the company's last 10 posts, delete one. Only the company's owner or members can publish; anyone else gets a 403, and another company's post id is not reachable from this employer area.
- The company page now has a Posts tab, with the real post count on the tab, each post's body, date, who published it, and its like and comment counts. Before the first post the tab says so instead of showing placeholder cards.
- Company posts are public and deliberately kept out of the personal feed, so the feed stays a people feed and the company page stays the company's own channel.
- Tests: CompanyPostsTest 8 passed (24 assertions) - publish and render, honest empty state, feed exclusion, 403 for a non-manager, required body and the length cap, owner delete, cross-company refusal, per-company counts. Full Pest 436 passed (2140 assertions).
- Browser E2E: batch1 step 2 now opens the Posts tab and asserts the real post, screenshot /downloads/b1-company-posts.png; all 9 steps green.

Honest limits: a company post cannot carry an image or a job link yet, there is no scheduling, no per-post analytics beyond the like and comment counts, and comments on company posts are not enabled (the comment UI lives in the feed).

## Phase MS1: direct messages (Dec 4, 2026)

- Migration `2026_12_04_160000_phaseMS1_messaging` (additive only): new `conversations` (candidate, employer, company, job, last_message_at) and `messages` (conversation, sender, body, read_at) tables.
- `App\Services\Messaging\Messaging`: finds the user who speaks for a company (owner, else first member), starts or reuses a thread, sends with a 4000-character cap, marks the other party's messages read, counts unread. Every call checks that the caller is a participant.
- `/messages` is one inbox for both sides: the thread list with the other person, company and job, then the conversation and a reply box. Opening a thread marks the other side's messages read.
- The company page gains "Message the employer", which opens or reuses the thread with that company's employer account and redirects to it. A company with no employer account says so instead of opening an empty thread; an employer viewing their own company sees no button.
- Nothing is emailed and nothing is pushed: a message is a row in the database, and the unread count is a real query. There is no notification for a new message yet.
- Browser E2E: batch1 now seeds one real thread (candidate and employer, two messages) and runs a Messages step - the thread renders both sides, a reply is sent and appears, screenshot /downloads/b1-messages.png. The company page step also asserts the "Message the employer" button is there for a signed-in candidate. 10 steps green.
- Tests: MessagingTest 9 passed (27 assertions) - start from the company page, reuse on second click, no-employer honest message, delivery and read receipts, employer reply, stranger gets a 404 and cannot send, empty and over-cap refusal, honest empty inbox, HTML escaping. Full Pest 445 passed (2167 assertions).
- Fixed a flaky older test while running the suite: Phase4DashboardTest asserted that the dashboard HTML never contains the string "77" to prove another user's analysis was hidden; any unrelated number containing 77 in a random fixture broke it. It now asserts the analysis section is absent, which is what it meant.

## Phase RB1: entitlements and RBAC audit (Dec 4, 2026)

The plan and role machinery was already built (Phase I and G); this phase is the audit that it is actually enforced where it is claimed, plus the tests that keep it that way. No new tables, no behaviour change except the Messages nav icon.

- AI features: all five (`ats_ai`, `skills_gap`, `interview_prep`, `application_assist`, `rerank`) are checked one by one against the plan's feature list at the point of use, before any provider call, and `null` features still means "everything included". A free user asking for a paid feature is refused with no `ai_results` row written.
- CV cap: comes from the plan (`max_cvs`), is enforced on upload, and moves when the plan changes (1 -> 3 when a pro plan is assigned).
- Admin area: a candidate gets 403 on /admin and /admin/plans; `admin` and `super_admin` both get in through the `staff` middleware.
- Super-admin actions stay super-admin only: registry lookup on a company page and the market recompute are 403 for a plain `admin`, and the lookup controls are not even rendered for them.
- Prices: no plan carries a price. An invoice for a subscription whose plan has no price records `amount_cents = null` and the currency, rather than inventing a number.
- Tests: PlanEnforcementTest 7 passed (31 assertions). Full Pest 452 passed (2198 assertions).
- Cosmetic: the Messages nav item now has its own chat glyph instead of sharing the notification bell.

Honest limits of this phase:
- The audit proves the gates that exist; it does not invent limits that were never specified. There is no per-plan limit on saved searches, applications, API tokens or exports because the user never set one, so nothing is gated there.
- No real payment provider is connected, so "paid" plans are assigned by an admin by hand and no money moves.
- Role permissions exist (8 permission rows) but the app gates on roles, not on individual permissions; that is consistent today because no screen needs finer granularity yet.

## Phase M1: media on posts (Dec 4, 2026)

- Migration `2026_12_04_170000_phaseM1_post_media` (additive only): new `post_media` (post, user, kind, path, mime, size_bytes, position) and plans +storage_mb.
- Feed and company posts accept up to four images (JPEG, PNG, WebP, GIF, 5 MB each) or one video (MP4, WebM, MOV, 25 MB), never both. The type is decided by reading the file's real content with `finfo`, not its name, so a PHP file renamed `.jpg` is refused and nothing is stored.
- Storage: the local `public` disk under `posts/{user_id}/{random}.{ext}`. Rendered URLs are root-relative (`/storage/...`), so a wrong APP_URL cannot break the images. Deleting a post deletes its files first, then the row; deleting the media never leaves an orphan file behind.
- Per-plan allowance: `plans.storage_mb`, checked against the user's real stored bytes before anything is written. Over the allowance the post is refused and rolled back, with a message naming the limit. The allowance numbers are provisional (100 MB default) and are storage limits, not prices - the user still has to set real ones.
- Company posts carry media too, through the employer company page, and the company page's Posts tab renders it.
- Tests: PostMediaTest 9 passed (37 assertions) - image stored and rendered, video stored and rendered, content-vs-name spoof refused, four-image cap, image/video mix refused, plan allowance enforced, delete removes files and rows, company post media, per-user byte counting. Full Pest 463 passed (2240 assertions).
- Browser E2E: batch1 gains a real upload step (a 900x500 PNG through the composer) and asserts the image actually loads from storage and lays out with a real box; 11 steps green, screenshot /downloads/b1-media-light.png. I inspected it: the composer button reads "Add photos or video", the post shows the picture in a 16:9 box, and the like/comment row sits under it.
- Also added QueryBudgetTest as a regression guard: it counts the queries each social screen really runs and fails if the numbers climb (currently feed 7, connections 9, company page 9, inbox 17).

Honest limits of this phase:
- This is the local public disk, not a managed media service: no CDN, no transcoding, no resizing, no thumbnails. A 5 MB photo is served at full size, and a 25 MB video is streamed straight from the app server.
- Video is accepted by container type only; duration and codec are not inspected (no ffprobe on this box), so a long, badly encoded video is allowed as long as it is under 25 MB.
- Images render in a 16:9 box with `object-fit: cover`, so a portrait photo is cropped. There is no lightbox and no alt text editing.
- Nothing re-encodes uploads, so EXIF metadata (including GPS) stays in the file as uploaded.
- The storage allowance is enforced on upload only; lowering a plan does not delete existing files.

## Phase MOD1: reports and moderation (Dec 4, 2026)

- Migration `2026_12_04_180000_phaseMOD1_moderation` (additive only): new `content_reports` (reporter, type, target_id, reason, status, handled_by, handled_at, note) and a `hidden_at` column on posts, post_comments and messages.
- Users can report a post, a comment or a message with a reason. Empty reasons are refused, a second open report by the same person on the same row is refused, and a report about content that no longer exists is refused.
- Admin queue at `/admin/moderation` (staff only): open count, filter by status, the reporter, the reason, a quoted excerpt of the reported content, and three actions - hide, delete, dismiss. A note typed on the page is stored with the action.
- Hide keeps the row and takes it out of view: a hidden post leaves the feed and the company page (and its tab count), a hidden comment disappears from the feed, a hidden message disappears from the thread. Nothing is destroyed, so the record survives.
- Delete removes the row for good, purges a post's media files first, and closes the report. Dismiss leaves the content alone and closes the report.
- Every hide, delete and dismiss writes an audit row (`moderation.hidden`, `moderation.deleted`, `moderation.dismissed`) with the type and the target id.
- When several people report the same row, handling one closes the others with the same outcome, so the queue does not keep duplicates.
- Tests: ModerationTest 10 passed (42 assertions) - report once, report comment and message, staff-only queue, staff see reason and content, hide removes it from the feed and audits, delete removes post and media, dismiss keeps content, hidden comment and hidden message leave view, unknown target refused. Full Pest 473 passed (2282 assertions).
- Browser E2E: batch1 logs in as staff, opens the queue, finds the seeded report, hides it and reads the confirmation. 12 steps green, screenshot /downloads/b1-moderation-light.png (inspected: header count, filter, note field, report card with reason and quoted content, three actions).

Honest limits of this phase:
- There is no appeal, no reporter notification and no message to the author when their content is hidden or deleted. The action is recorded, but the person affected is not told.
- Hidden content is hidden everywhere it is rendered by the queries above; there is no separate "shadow" mode and no way for the author to see their own hidden row.
- No automated detection, no keyword filter, no rate limit on reporting beyond the duplicate check.
- Moderators see the content inline in the queue; there is no full-content view with media for a reported post, only the text excerpt.

## Phase P1: application pipeline to the user's spec (Dec 4, 2026)

What already existed before this phase: a per-user application tracker with a kanban board, stage moves with a logged history, notes, a next step and due date, follow-up suggestions, snooze, archive, an automatic `applied_at` stamp, a follow-up reminder notification, and one application per user per job. It never submits anything.

What this phase added or changed:
- Stage names now read the way the user asked: Saved, Applied, Reviewing, Interview, Offer, Hired, Rejected, plus Withdrawn (kept because the tracker already let someone withdraw). The stored keys are unchanged (`wishlist`, `screening`), so no data migration was needed and no existing row moved.
- New `application_interviews` table (additive): scheduled time, type (phone, video call, on site, take-home task), where or link, interviewer, notes, outcome. Interviews are listed on the application in time order, can be removed, and each add or outcome change is written to the application history.
- Each application can record which CV version went with it, chosen from the user's own CVs. A CV id belonging to another user is refused.
- The details panel states plainly that the tracker records what the user did and never submits an application to an employer for them.
- Tests: PipelineTest 9 passed (27 assertions) - stage names and order, interview recorded with all fields and listed, missing date and unknown type refused, interview removed, another user gets a 404, CV version saved and ownership enforced, the honesty line rendered, five stage moves logged. Full Pest 482 passed (2309 assertions). The older PhaseC tests and the phasec browser script asserted the old labels; both were updated to the new ones, which is a label change, not a behaviour change.
- Browser: phasec E2E re-run green (6 steps) - track a job, move it between stages, notes and due date, manual add, archive, phone layout.

Honest limits of this phase:
- Interview reminders were not scheduled in this phase; they were added in Phase P1b below.
- No calendar integration, no ICS export, no email parsing of invitations.
- Interview outcome is recorded but does not move the stage automatically.
- Nothing checks whether a CV was really sent to an employer; the CV field is the user's own record.

## Phase I18N1: Arabic and English with real RTL (Dec 4, 2026)

What already existed: a per-user `locale` column, a `SetUserLocale` middleware, an `ar.json` with 80 keys, a language select buried on the Appearance settings page, and a base `[dir=rtl]` CSS block.

What this phase added:
- A language switcher (EN / ع) in the top bar of every signed-in screen, posting to `POST /language/{locale}`. The choice is saved on the user row and applied on the next request.
- `lang/ar.json` grew from 80 to 280 keys, covering the layout, dashboard, jobs list, job detail, company page, profile, applications (including the interview panel), messages and feed.
- Arabic date formatting without the intl extension: `App\Support\Dates::format()` prints Arabic month names and a ص/م clock for `ar`, and `4 Dec 2026, 6:20 PM` for `en`. All 17 `toDayDateTimeString()` calls in the views were replaced. Digits stay Western, as used in Egypt.
- RTL layout fixes for the signed-in shell: table cells, notification badge, top-bar user, own message bubbles, analysis accent border, mobile off-canvas sidebar sliding from the right.
- Tests: LanguageTest 13 passed - default LTR, switch to Arabic persists and renders `dir="rtl"` with Arabic navigation, unsupported locale 404, switch back to English, seven main screens render Arabic with RTL, every key in `ar.json` resolves to its Arabic value, the Appearance page still saves Arabic, and date localization in both locales.

Honest limits:
- Coverage: every `__()` string in every Blade view now has an Arabic entry (475 keys), including the admin panels, employer area, moderation queue, auth and the landing page. What is still English is text that never went through the translator: validation messages from Laravel, model attribute names, seeded content, and any string built in PHP rather than a view.
- Anything built in Blade from data (job titles, company names, descriptions, notes) is shown as stored. No machine translation of content.
- The `ar.json` strings are keyed by the English source text, so a future wording change to an English label silently drops its Arabic until the key is updated.
- No RTL check of the email templates, no Arabic search stemming (MySQL full-text search is configured for English), and no Arabic-language AI prompts.
- No automated visual regression for RTL; the check is a browser screenshot plus the tests above.
- Interview reminders are still missing (recorded under Phase P1): an interview date is stored and shown, but nothing notifies the user before it.

## Phase P1b: interview reminders (Dec 4, 2026)

What this added:
- `application_interviews.reminded_at` (additive), so an interview is only announced once.
- `App\Notifications\InterviewSoon`: in-app and email, following the same per-user notification preferences as the follow-up reminder. The mail says what the interview is, when it is and where, and links to the applications page. It never contacts an employer.
- `NotificationCenter::sendInterviewReminders()`: interviews in the next 24 hours whose outcome is still open and which have not been reminded yet, grouped per user, at most 10 per message.
- `notifications:send --kind=interviews`, scheduled hourly in `routes/console.php`. Without a server cron it does not run on its own, the same limit as every other scheduled command here.
- Tests: InterviewReminderTest 3 passed (13 assertions) - a reminder is written once with the interview's title, company and place, and a second run adds nothing; interviews in the past, more than a day away, already finished or already reminded are skipped; a user who turned the in-app channel off gets nothing. Full Pest 501 passed (2373 assertions).

Honest limits:
- The window is 24 hours and the schedule is hourly, so a user hears about an interview somewhere between 23 and 24 hours before it, not at a time they choose.
- Only the in-app and email channels; no push notification and no SMS.
- Nothing is added to a calendar and there is no ICS export.
- A reminder is sent once per interview. Changing the interview's date does not re-arm it.

## Phase A1: admin analytics (Dec 4, 2026)

What already existed: admin pages for users, sources, credentials, merges, AI usage, job intelligence, audit logs, health, queue, scheduler, failed jobs, source health, usage, plans, invoices, moderation and company reviews. The admin overview showed four counts.

What this phase added:
- `App\Services\Analytics\PlatformMetrics`: users (total, new in 7 and 30 days, email verified), jobs (total, added in the last 7 days, grouped by status), applications (total, every stage in the user's order including the empty ones, interviews still ahead), messages, posts, companies, signups per day for the last 14 days with empty days shown as zero, and the five companies with the most jobs.
- `/admin/analytics` behind the same staff middleware as the rest of admin, with a nav entry. Every number is a live count; nothing is cached, estimated or invented.
- Tests: AdminAnalyticsTest 3 passed (13 assertions) - real counts on a seeded fixture including an empty stage reading zero, a candidate gets 403, and the page renders Arabic with `dir="rtl"`. Full Pest 504 passed (2386 assertions).

Honest limits:
- The page counts; it does not chart. No retention or cohort maths, no revenue (there is no payment provider yet), no per-source job counts because the source column is on the source records rather than on jobs.
- Each visit runs its queries fresh. On a large catalogue the signup and status groupings should be indexed and cached; that work is not done.
- No export and no date-range picker: the windows are fixed at 7, 14 and 30 days.

## Phase A2: analytics indexes, a short cache, a date range and per-source jobs (Dec 4, 2026)

- Additive migration adding only the indexes that were missing: `users.created_at`, `users.email_verified_at`, `jobs.created_at`, `applications.stage`, and `source_job_records(source_id, separated_at)`. Each one is skipped if it already exists, so re-running is safe.
- The metrics are cached for at most 60 seconds per window, and the page prints the time the numbers were counted, so a cached view never looks live when it is not.
- A date range selector (7, 14, 30 or 90 days) drives the signup table.
- Jobs per source, counting distinct jobs from the source records that are not separated.
- Tests: AdminAnalyticsTest 4 passed (17 assertions) - real counts, candidate 403, Arabic RTL, per-source counts and the window switch. Full Pest 505 passed (2390 assertions).

Honest limits:
- The cache is a plain 60-second key in whatever cache store is configured; there is no explicit invalidation when a user signs up or an application moves.
- The date range only affects the signup table; the other cards keep their fixed 7 and 30 day windows.
- Per-source counts read the source records, so a job imported without a source record is not counted there.

## Phase P1c: upcoming interviews on the dashboard (Dec 4, 2026)

- The candidate dashboard now shows the next three interviews the user recorded (title, company, date and type) with a link into the pipeline, and stays quiet when there are none.
- Fixed a crash found while testing this: the dashboard's recent-applications list built a job link even when the application had no job attached, which threw for manually added applications. It now links only when there is a job.
- Tests: InterviewReminderTest 4 passed (18 assertions); full Pest 506 passed (2395 assertions). A browser check (`e2e/interview-card.e2e.mjs`) logs in as the seeded candidate and confirms the card renders with the interview it was given.

## Phase A3: query budgets for the two newest heavy screens (Dec 4, 2026)

- Measured query counts with a listener, not by reading code: the admin analytics page runs 20 queries and the candidate dashboard 19 on a seeded fixture (five applications, one company). Both are now guarded at 24 in QueryBudgetTest, so a future N+1 shows up as a failing test rather than a slow page.
- Full Pest 508 passed (2401 assertions).
- Limit: a query count is not a timing test. It catches N+1 growth, not a slow query, and the numbers were measured on the test database with small fixtures, not on a large catalogue.

## Phase MS2: unread messages badge in the navigation (Dec 4, 2026)

- The Messages item in the sidebar now carries an unread count, the same way Notifications does, using the unread counter the messaging service already had. It reads only messages sent to the user, not his own.
- Tests: MessagingTest 10 passed (33 assertions) - the badge renders the real count and drops once a thread is opened. Browser check `e2e/messages-badge.e2e.mjs` shows the badge reading 3 and dropping to 1 after opening one thread, with the screenshot taken from that run.
- Limit: the badge counts across every thread and does not poll, so it updates on the next page load rather than live; there is no per-thread indicator beyond the read state inside the inbox.

## Phase S1: Arbeitnow as a real, keyless source (Dec 4, 2026)

What was checked before writing code, and what was rejected:
- **Arbeitnow** (`/api/job-board-api`): answers with a real 2.2 MB page of 300 jobs. Its own terms travel in the response: free public API, do not abuse it, link back appreciated, and **commercial use needs their agreement first**. Ships disabled and credits them through the source attribution.
- **Himalayas**: the API answers, but their terms forbid automated data gathering and explicitly forbid passing listings to job boards or aggregators, including through feeds or JobPosting structured data. Not used.
- **We Work Remotely**: the RSS feed answers, but the terms page returns 403 to any non-browser request, so permission could not be read. Not used.
- **SmartRecruiters, Workable, Ashby, Recruitee, Personio**: per-company board APIs meant to publish a company's own board. The two SmartRecruiters slugs tried returned zero postings, Workable returned an empty list, and their terms are written for the company's own site rather than for aggregation. None added.
- **The Muse** (403 challenge) and **Jobicy** (API answers, docs page 403 behind a challenge) could not be confirmed on terms. Not added.

What this phase added:
- `App\Services\Sources\Adapters\ArbeitnowAdapter`: page-capped at two pages, maps slug, title, company, description, location, remote flag, job type, publish time and the job URL. It never invents a salary because the feed carries none.
- `sources:run` used to keep its own hardcoded list of adapters while the scheduler used another, so a new adapter had to be wired twice and `sources:run arbeitnow` reported "no adapter implemented". It now asks `SourceDispatcher` for the adapter, so there is one registry.
- A SourceSeeder row for Arbeitnow, disabled by default like every other source.

Real import, run once against the dev database: **600 fetched, 295 created, 296 updated, 1 merged, 8 failed, 0 rejected**, from two API pages. 296 source records for 296 distinct jobs.
Link validity: plain HTTP requests to the stored links return **403** (the host refuses datacenter traffic), so they were checked in a real browser instead: **4 of 4 sampled job pages loaded** with the right title and body. The stored link is the Arbeitnow job page, not the employer's own form, so applying is one click through their page rather than a direct employer link.
Tests: ArbeitnowSourceTest 4 passed (13 assertions) - field mapping, rows without a title, company or URL skipped, the page cap honoured, and the source shipping disabled.

Honest limits: commercial use of Arbeitnow needs their agreement, so the source stays disabled until the user decides; the feed has no salary, no employer application URL and no structured location beyond a string; and the only worldwide keyless source that passed both the fetch and the terms check is Arbeitnow, so this phase adds one source, not several.

## Phase SEO1: the crawlable baseline (Dec 4, 2026)

- `GET /sitemap.xml` lists only the pages a signed-out visitor can read today: the landing page, sign-in and register. Job and company pages are deliberately absent, not listed-and-blocked, because they still require a sign-in.
- `robots.txt` disallows the signed-in areas (dashboard, admin, settings, applications, messages, CVs, notifications) and points at the sitemap. The sitemap host is a placeholder until the deploy URL is known.
- Canonical and Open Graph tags on the landing page, and `noindex, nofollow` plus a canonical on the signed-in layout, so app pages never compete in search results.
- Tests: SeoTest 4 passed (14 assertions) - sitemap shape and exclusions, canonical and OG on the landing page, noindex on an app page, robots pointing at the sitemap.

Not done yet, and waiting on a decision: JobPosting structured data. It belongs only on public job pages, and no job page is public today. The agreed direction is a per-source `public_visible` flag, off by default, set only for sources whose terms clearly permit public redistribution; Greenhouse and Lever boards are the first to check.

## Phase SEO2: terms verdict, option 2 built, the flag ready for later (Dec 4, 2026)

Terms read before anything was made public:
- **Greenhouse Job Board API** documents embedding one company's own board; no redistribution grant, and the terms page returned 404 on the URLs tried.
- **Lever Postings API** says in its own documentation that it is designed to help you create *your* company's job site, lists "job postings for your company", and notes it does not support cross-origin requests from sites outside the company's domains.
- Himalayas forbids aggregation explicitly, We Work Remotely's terms return 403, Arbeitnow needs commercial agreement, and the per-company board APIs (SmartRecruiters, Workable, Ashby, Recruitee, Personio) are written for the company's own site.

Conclusion, stated plainly: **no source's terms clearly allow third-party public redistribution today**, so option 2 was built and no job page was made public.

What is in place:
- `docs/SEO.md` records the decision, the evidence per source, and the exact steps that would change it.
- `sources.public_visible` (additive, boolean, default false) with a test that no source ships public, so flipping one source later is a contained change.
- Tests that a job page carries **no** `application/ld+json`, no `JobPosting` markup and `noindex, nofollow`, and that a signed-out visitor is redirected away from a job page.
- Full Pest 520 passed (2444 assertions).


## Phase PF1/PF2: the missing profile sections, endorsements and recommendations (Dec 4, 2026)

What the profile already had: personal and professional fields, experience, education, certifications, projects, languages, skills, preferences, about, public/private visibility, avatar and cover.

What this phase adds, all additive:
- **Publications** (`candidate_publications`), **awards** (`candidate_awards`) and **volunteer experience** (`candidate_volunteer_experiences`), each owned by a candidate profile and edited in the same repeatable-row style as certifications, with the section counts added to the profile summary.
- **Recommendations** (`profile_recommendations`): another signed-in user writes one from the public profile; it arrives as `pending`, the owner sees it in the editor and chooses *Show it* or *Hide it*, and only an `accepted` row is ever rendered publicly. One recommendation per author per profile; a hidden one cannot be re-submitted to get back in front of the owner.
- **Skill endorsements** (`skill_endorsements`): one row per (profile, skill, endorser). Counts on the public profile and in the owner's editor are real `count(*)` values, so a skill nobody endorsed reads 0 endorsements.
- Both interactions only work on a profile the owner made public, and never on your own: your own profile returns 403, a private or unknown one 404 (so a private profile never confirms it exists). Endorsing a skill the profile does not list is a 404.
- Recommendations notify the owner through the existing notification system (database + mail per their notification preferences).
- Arabic strings added for every new label (30 keys), and the recommendations block in the notifications page has its own branch.

Honest completion percentage: `calculateCompletion()` still counts only the nine core fields plus skills, experience and education. The optional sections (publications, awards, volunteering, recommendations, endorsements) do **not** move the number, so filling a paper or an award can never push a profile towards 100% while the core fields are empty. A test pins that: adding one of each leaves the percentage unchanged.

Visual check: public profile with all three new sections, a recommendation and real endorsement counts, plus the owner's editor showing the accepted recommendation and `MySQL - 1`, captured from the committed build (`e2e/profile-sections.e2e.mjs`, screenshots `pf1-public-profile.png`, `pf2-endorsed.png`, `pf1-owner-recommendations.png`).

Tests: ProfileSectionsTest 6 passed (35 assertions) and RecommendationEndorsementTest 8 passed (43 assertions) - saving and reloading each new section, validation (title required, `javascript:` URL refused, end date before start refused), public vs private rendering, another user's recommendation id refused with 404, self-recommendation and self-endorsement refused, duplicate endorsement not counted twice, and the completion percentage staying honest. Full Pest **534 passed (2522 assertions)**.

Known limits: a MySQL index name longer than 64 characters had to be shortened by hand (`skill_endorsements_unique`); the recommendation body is plain text with newlines kept; there is no recommendation report or block path yet - blocking is the next phase.

## Phase BLK1: blocking a person (Dec 4, 2026)

`user_blocks` stores one row per direction (`blocker_id`, `blocked_id`, unique pair). The row records who blocked whom; the effect is mutual, and every check goes through `UserBlock::between()`, so it does not matter which side pressed the button.

Where it bites:
- **Messages**: `Messaging::send()` and `Messaging::start()` refuse a blocked pair in either direction. In the inbox the composer is replaced with "Messaging is unavailable with this person." for both sides; the person who set the block gets an Unblock button there, the other side gets nothing (so a block is never announced to the person who was blocked).
- **Posts**: the feed excludes posts from people in either direction of a block, and their comments are filtered out of visible posts. `Post::visibleTo()` returns false for a blocked pair, so reacting, commenting or opening the post is a 404 rather than a silent no-op.
- **Notifications**: a like or comment from a blocked pair never notifies the other side.
- Nothing is deleted: block rows, threads, messages and posts all stay in the database, so unblocking puts everything back.

Where you can block: from a public profile (`POST /p/{slug}/block`, `DELETE` to unblock, both 404 on a private profile and 403 on your own) and from an open message thread. `GET /settings/blocked` lists who you blocked with an Unblock button per row; the privacy page links to it. Blocking twice does not create a second row, and unblocking someone else's block id is a 404.

Arabic: 15 new keys. Tests: BlockingTest 8 passed (42 assertions) - block from profile and from a thread, self-block and private-profile refusal, messages refused in both directions and a new thread refused, composer state on both sides, feed hiding in both directions, comments 404, settings list and unblock, another user's block id refused. Full Pest **542 passed (2564 assertions)**.

Visual check: `e2e/block.e2e.mjs` blocks from the thread as one user, confirms the other side has no composer and no unblock button, then unblocks from settings and confirms messaging returns; screenshots `blk1-thread-blocked.png` and `blk1-blocked-settings.png`, inspected.

Known limits: a block does not hide a public profile page itself, only posts and messages; and blocking does not touch an existing connection, follow or application - those are separate actions the user still controls.

## Phase SRCH1: professional people search (Dec 4, 2026)

`GET /people` (signed in) searches by name, company, skill and location, in any combination.

- **Only public profiles are searchable.** The query joins `users` and requires `profile_public = true`, so a private profile can never appear in a result, a count or a page. The page says so above the form instead of pretending to search everyone.
- **Blocked people are excluded in both directions**, using the same helper the feed uses.
- **Real queries, no mocks**: name and location are prefix matches (`full_name LIKE 'x%'`, city or country) which is what the indexes can serve; company and skill match anywhere in the value through `candidate_experiences.company` and `skills.name`. New indexes: `candidate_profiles.full_name`, `candidate_profiles.current_city`, `users.profile_public`. A test asserts those indexes exist.
- **Honest states**: before you search it says to type something; when nothing matches it says "No public profiles match these filters", and the count reads `0 people found` rather than hiding the row.
- Results show name, headline, city/country, current company, up to six skills and a link to the public profile.

Arabic: 11 new keys. Tests: PeopleSearchTest 6 passed (24 assertions) - each of the four filters, private profiles never listed, blocks in both directions, the prompt and empty state, sign-in required, and the index check. Full Pest **548 passed (2588 assertions)**.

Visual check: `e2e/people-search.e2e.mjs` searches as a real user, reads a real count and then the empty state; screenshots `srch1-people.png` and `srch1-empty.png`, inspected.

Known limits: prefix matching means "mar" finds "Mariam" but "ari" does not, which is deliberate so the index is used; search covers candidate profiles only, not companies (those have their own pages); and there is no ranking beyond alphabetical order.

## Phase DEP1: deployment runbook and the migration path, proved (Dec 4, 2026)

`DEPLOY.md` is the runbook for an install that already has real data: backup commands (database, `.env`, uploaded media), then the ordered deploy - maintenance mode, pull, `composer install --no-dev`, `storage:link`, `migrate --force`, the four caches, `queue:restart`, back up - with the two steps people skip (`storage:link`, `queue:restart`) called out and the `.env` values that decide whether the site works.

It also carries: all 51 migrations in order with what each creates or alters; the single cron line and the nine scheduled commands with their times; a supervisor block for the queue worker; what to do when a migration fails (the three realistic errors and the restore path); and the rollback procedure.

The path was then proved, not asserted: a `mysqldump --single-transaction` of the working database (31 MB, 77 tables, 3,984 jobs, 4,075 source records, 265 companies) was restored into a scratch database, `migrate:rollback --step=4` took the four newest migrations back off it, and `migrate --force` ran them forward again. Every one of the 71 tables that existed before kept an identical row count; the only row difference in the whole database was `migrations` 47 -> 51. Six tables were added and are empty, as they should be on an existing install.

Verified claims rather than assumed ones: no migration contains a row update, insert or delete (searched); `route:cache`, `config:cache`, `view:cache` and `event:cache` all run clean on this codebase; the queue table really is `jobs_queue` because `jobs` is the job board.

Honest limits: the dev box has no PHP 8.2 binary, so the first 8.2 run is on his server; and the older 47 migrations were not replayed one by one against an old dump - they create tables or add columns and touch no rows, which is why the no-row-changed check is the bar that matters.

## Phase REV1: company reviews (Dec 4, 2026)

A **Reviews** tab on the company page. `company_reviews` holds one row per person per company (unique pair), with a 1-5 rating, an optional title and the body.

Eligibility is the point: you can review a company only if you **follow it** or **applied to one of its jobs** (`CompanyReview::eligible`). Someone with no relationship gets the honest line "Follow this company or apply to one of its jobs to write a review", and a direct call to `submitReview` is a 403, not a silent no-op. Saving again replaces your own review rather than adding a second one, and the form arrives pre-filled with what you already wrote.

Honest numbers: the tab shows `average / 5` and the count only when there is at least one review; with none it says "No reviews yet" and shows no fake zero-star summary.

Arabic: 14 new keys. Tests: CompanyReviewsTest 5 passed (23 assertions) - empty state, review from a follower, review from an applicant, refusal for a stranger (403), rating and body validation, and one row per person with the edit replacing the old text. Full Pest **553 passed (2611 assertions)**.

Visual check: `e2e/company-reviews.e2e.mjs` opens the seeded company's Reviews tab as a follower; screenshot `rev1-company-reviews.png` inspected, and the first pass caught the edit form opening empty - fixed by pre-filling it from the saved review and re-shot.

Known limits: reviews are text and a rating, with no moderation queue yet (they can be reported through the existing report path only if the user writes one as a post); and there is no employer reply.

## Phase EV1: employer verification and job alerts (Dec 4, 2026)

**Employer verification is a request an admin approves, and approval is the only thing that sets `companies.verified_at`.** The `employer_verifications` table holds the request (company, who asked, message, status `pending`/`approved`/`rejected`, the admin's note, who reviewed it and when).

On the employer's company page there is a Verification card with three honest states: the green badge when the company is verified, "Request pending review" while one is open, and the admin's rejection note with a "Request again" button when it was turned down. An employer cannot verify themselves - the only code that writes `verified_at` is `EmployerVerification::decide()`, which an admin calls. Asking twice is refused while a request is open, and asking again once already verified is refused too. A pending request is one per company.

Staff get a queue at `/admin/verifications` (nav: "Verification requests") showing the company, who asked, the message and the age of the request, with Approve and Reject. Both write an audit row (`employer.verification_approved`, `employer.verification_rejected`) carrying the admin's note, so the decision is traceable. The route is inside the admin group, so a non-staff account gets a 403.

**Job alerts for saved searches already existed; what this phase adds is the honest channel story.** `NotificationCenter::sendSavedSearchAlerts` runs daily and weekly from the scheduler and writes an in-app notification with the new matches since the last run, with no repeats when nothing new has appeared. Email is wired to the same alert: with a real mailer configured, the alert addresses both the in-app and mail channels; on this box `MAIL_MAILER=log`, so the mail half is written to the log and never leaves the machine. To make that visible instead of silent, the admin Health page now has a **mail** row that reads "not ok" while the mailer is `log` or `array` and says in plain words that email alerts are written to the log until `MAIL_*` is set.

Arabic: 23 new keys (595 total). Tests: EmployerVerificationTest 7 passed (28 assertions) - request creates a pending row and does not verify, approval sets `verified_at`, rejection keeps it null and stores the note, a non-admin gets 403 on the queue and cannot call approve, a second request is refused while one is open, a verified company cannot ask again, and the employer page renders the right state at each step. JobAlertsTest 3 passed - in-app alert with mail off, both channels addressed with mail on, and no alert when there is nothing new. Full Pest **563 passed (2650 assertions)**.

Visual check: `e2e/employer-verification.e2e.mjs` drives the whole path as real accounts - no verified badge at the start, request, pending state, admin approves with a note, badge present on return. Screenshots `ev1-employer-request.png`, `ev2-admin-queue.png`, `ev3-admin-approved.png`, `ev4-employer-verified.png`, inspected.

Along the way the screenshots caught two layout problems, both fixed: the staff navigation ended behind the pinned sidebar footer with no way to reach the lower items, so the nav now scrolls (`min-height:0; overflow-y:auto` on `.sidebar nav`) and the queue item is reachable and shows as active; and the verified state was plain green text, now a green "Verified" badge (with the new `check` icon) plus the approval date, matching the badge on the public company page.

Known limits: **no email is actually sent until SMTP is provided** (`MAIL_*` in `.env`), and the Health row is what tells him so; an employer cannot withdraw an open request; there is no notification to the employer when the decision lands (they see it next time they open the company page); and the verified badge is a trust signal on the profile only - it does not unlock any extra capability yet.

## Phase UM1: staff user management (Dec 4, 2026)

The Users page was a bare table with a suspend toggle and no reason. It is now the page staff actually need.

**The list** carries four real counts from the users table (all accounts, candidates, staff, suspended), a search over name and email, a status filter and a role filter, and per row: name linking to the detail page, email, role select, status badge, application count, last login. Suspending asks for a reason in a row that opens underneath, and the row shows a Suspended badge afterwards with a Reinstate link.

**The detail page** (`/admin/users/{id}`) shows the account as it stands: status and role badges, email verification, join date, last login, the candidate headline with city and years of experience when there is one, and the role select. Then the suspension card (reason, when, by whom, reinstate), the applications with a real count and the newest five, the posts with a count, and the staff actions on this account - suspensions, reinstatements and role changes read out of the audit log.

**Suspension is one code path.** `User::suspend($admin, $reason)` requires a non-empty reason, writes `status`, `suspended_at`, `suspended_reason` and `suspended_by`, and writes an `admin.user_suspended` audit row carrying the same text. `User::reinstate()` clears those fields and audits `admin.user_reinstated` with the reason it cleared. Nothing in the UI deletes a user, and a test asserts the account is still there after the full suspend/reinstate cycle.

**Enforcement is in three places, because there are three ways in.** The sign-in form refuses a suspended account and shows the reason; the `active` middleware ends an existing session on its next request and shows the reason; and the OTP and two-factor challenges now re-check the status before signing in, so a suspension that lands between the password step and the code still blocks. A plain admin cannot suspend a super admin or themselves (403), and the list and detail pages are staff-only.

Tests: UserManagementTest 9 passed (53 assertions) - real counts, search by name and email, a suspension with no reason writes nothing, a suspension with a reason sets the fields and the audit row and blocks sign-in, an existing session is ended, the detail page shows real applications and posts and last login, suspend and reinstate from the detail page, a plain admin blocked from staff accounts and self-suspension, and 403 for candidates on both pages. AuthorizationTest updated to the new suspend flow. Full Pest **572 passed (2703 assertions)**.

Visual check: `e2e/user-management.e2e.mjs` searches the list as a real admin, suspends with a reason, opens the detail page and reinstates. Screenshots `um1-users.png`, `um2-suspended.png`, `um3-detail-suspended.png`, `um4-detail-active.png`, inspected - the first pass had the count cards stacked full width and the filters stacked, both fixed and re-shot.

Honest limits: the reason is shown to the account holder at sign-in, so it must be written for them to read; there is no email to the suspended person (no SMTP yet); suspension does not touch their applications, posts or messages, which stay exactly as they were; and there is no time-limited suspension or automatic expiry.

## QA1 - Arabic coverage and mobile tables (visual sweep, part A)
- Sweep: 212 page/width/language combinations. Before: 143 flagged; after: overflow 0, clipped 0.
- Root cause of the untranslated Arabic: about 530 UI strings were hard-coded English in 48 views, and 20 more came from PHP (stage names, eligibility labels, match explanation, plurals). All now go through `__()`/`trans_choice`; lang/ar.json 648 -> 1247 keys.
- Guests can switch language (session-stored) from the landing page and auth card.
- `.table-wrap` now scrolls horizontally, fixing admin Job intelligence (docW 851) and AI usage (715) at 390.
- Known remaining Latin text on Arabic pages is data (job titles, company and country names, source names, skill names). Country/city names from the database are not translated.
- Tests: 572 passed (2703 assertions). LanguageTest still checks every ar.json key; a short allow-list keeps proper nouns and commands as-is.

## QA2 - My plan, dates, tap targets (Arabic, 390px)
- My plan: dates wrapped in an LTR isolate (no more flipped/clipped "26-12-04"), "all"/"open-ended"/invoice status translated, key/value table wraps instead of clipping, plan comparison stacks as labelled rows at <=900px (every header visible, no horizontal scroll).
- Same date isolate on admin plans/invoices and job detail.
- Mobile touch: buttons, selects and inputs are at least 44px tall, buttons 44px wide, table links and card titles have 44px hit area, hidden "Ctrl + K" hint on small screens (it overlapped the search placeholder), checkboxes 22px.
- Remaining under 44px by measurement: inline text links in running text (dashboard) and 22px checkboxes inside their label rows.
- Tests: 572 passed (2703 assertions).

## QA3 - Checkboxes, contrast, arrows, empty states (Arabic)
- Checkboxes: custom hollow box (border, white fill) with a tick when on; unchecked no longer looks checked. Applies to every checkbox except the hidden menu toggle.
- Contrast measured numerically with `e2e/qa-contrast.e2e.mjs` (WCAG ratio per text node, Arabic, 22 pages, staff, employer and candidate): failures were muted text on tinted backgrounds (4.17), green badge (4.27), eyebrow label (4.50 rounded). Darkened `--muted`, `--ok`, eyebrow colour and avatar gradient start (white on #7456F0 = 4.85:1). Remaining three flags are white text on gradient avatars, measured against a transparent background by the script (false positive; real ratio 4.85 to 6.89).
- Arrows: decorative arrows mirror in RTL.
- Feature and match-criteria labels (AI ATS review etc.) now translated.
- Matches empty state: no more "0 matches" under "Calculating"; after calculation with zero results an explanation shows.
- Tests: 572 passed (2703 assertions).

## PERF1 - Stalled-wait fallback, hot-query indexes, journey test, verified badge
- Employer dashboard: the verified stat was a bare Yes/No in a large bold font, and Arabic "لا" looked like the numeral ٧. It is now a check icon (inline SVG, not a font glyph) plus the word "Verified"/"موثّق", or "Not verified"/"غير موثّق".
- Waiting on a queued job never spins forever: `App\Support\Waiting` (90 s bound). Matches (first-seen clock in cache), CV analysis, CV optimize and per-job AI stop `wire:poll` after the bound and show a plain notice with a Refresh button. Tests in StalledWaitTest.
- Indexes (additive migration phasePERF1): jobs(status,deleted_at), jobs(deleted_at), posts(created_at), posts(visibility,hidden_at,created_at), notifications(notifiable,created_at), notifications(notifiable,read_at), applications(job_id,stage), applications(user_id,archived_at), job_matches(user_id,score,job_id). Nothing dropped.
- Caps added: inbox conversations 100 and thread messages 200, applications board 500, connection lists 200/100, blocked users 200, API tokens 100, saved searches 100. Feed reactions now loaded only for the 30 posts shown. Jobs search, matches, admin users, notifications, audit logs were already paginated.
- Measured on seeded MySQL (scale x5: 18,500 jobs, 10,000 users, 7,500 posts, 30,000 comments, matches for 18,500 jobs), one render, warm:

| page | queries before | ms before | queries after | ms after | slowest query ms | full scans |
|---|---|---|---|---|---|---|
| jobs search (q=backend) | 11 | 77.3 | 11 | 73 | 17.2 -> 15.45 | 1 -> 0 |
| jobs search (country+type+sort) | 11 | 61.8 | 11 | 59.2 | 17.87 -> 15.89 | 1 -> 0 |
| matches | 16 | 240.7 | 16 | 181.8 | 74.65 -> 57.81 | 0 -> 0 |
| feed | 12 | 54.5 | 12 | 56 | 9.67 -> 11.98 | 0 -> 0 |
| admin users | 8 | 28.6 | 8 | 25.9 | 8.82 -> 7.92 | 0 -> 0 |
| admin users (search) | 8 | 37.8 | 8 | 33.1 | 8.25 -> 7.82 | 0 -> 0 |

- Journey test (FullJourneyTest) runs on a fresh seeded install: employer posts, candidate registers, verifies by signed link, completes profile, searches, tracks and applies (record only), employer sees the row, other company does not, candidate moves stages with history.
- Not built: the product has no employer-side stage change and no notification to either side for these events (applications are records only, nothing is sent to the employer by design). The test asserts the employer receives no notification and nothing is auto-submitted.
- Suite: 578 tests, all passed.

## SRC1 - Jobicy and Himalayas sources, cross-source dedup, admin run page
Terms read on 2026-12-04 before adding anything:
- Jobicy (jobicy.com/jobs-rss-feed, fair use section): aggregators and storing are allowed, credit Jobicy, keep the Jobicy listing URL as apply link, 30 req/s per IP, honour 429 Retry-After. Added.
- Himalayas (himalayas.app/api and API terms clause 113): the earlier "forbidden" finding is out of date. Clause 30A now exempts the public API, and clause 113 allows showing jobs on your own job board without asking, if apply uses the supplied applicationLink, Himalayas is credited with a link, jobs are not passed to third parties (feeds, Google Jobs, JobPosting markup), and expired jobs are removed. Added with those conditions: apply link unchanged, expired jobs skipped, sources.redistributable=false hides Himalayas-only jobs from our personal API, job pages carry no JobPosting markup.
- We Work Remotely: NOT added. The RSS page invites use with attribution, but the API terms say not to use WWR data to build "a job advertising or job search service" and prohibit storing data. These conflict for a job search product. Needs written clarification from hello@weworkremotely.com.
- Remotive and Remote OK already existed.
- New: JobicyAdapter (cursor pages, 3 x 100) and HimalayasAdapter (cursor, 10 x 20), both disabled by default, 4 runs/day cap, 1 s gap between pages, 429 raises rate limited. Migration phaseSRC1 adds source_job_records.canonical_url (+index), sources.redistributable, and the two source rows.
- Dedup: a job is matched by (1) source + external id, (2) canonical URL on any source (host without www, no fragment, no utm/ref/source params, no trailing slash), (3) normalised title + company + location, where "Worldwide/Anywhere/Remote/blank" count as one place. Legacy fingerprints still match. A job another feed also carries keeps the earlier content and first_discovered_at, and gets a second source_job_records row.
- Admin Sources page: last run, outcome, fetched/added/duplicates/refreshed/rejected, errors in 7 days, last success, "Run now" (permission sources.manage, audit-logged, daily cap, 429 wait, approval and credentials checks; never enables the source; a real fetch with a DB write marks it working).
- Real run on throwaway DB jobhunter_src1 (migrate --seed, one live call each): remoteok 100 fetched/100 new; remotive 15/14 new + 1 merged inside the feed; jobicy 300/300 new; himalayas 200/200 new; 614 jobs, 615 records, 0 cross-source overlaps in live data (different time windows), 0 non-https links, 0 enabled sources. Seeded dedup pass on the same DB (60 jobs re-delivered by a second feed: 15 case/spacing variants, 15 decorated title + company suffix, 15 same URL with tracking and different title/place, 15 same title+company in another place): 45 merged, 15 kept separate, 0 wrongly merged. Running the same 60 again: 0 created, 0 merged, 60 refreshed.
- Tests: Src1SourcesTest (10). Suite 588 passed (2836 assertions), single full run.

## SRC2 - deep corpus: Himalayas backfill, first-import fold-in, stale sweep
- Himalayas backfill (`php artisan sources:backfill himalayas --pages=50 [--restart]`, or the Sources page button): pages the whole cursor feed, 1 s between pages, 429 stops the run and keeps the cursor and Retry-After, hard cap 100 pages per run (50 by default), 4 runs per day, cursor saved after every page so the next run continues there, state goes complete when nextCursor is null. Expired jobs are skipped and counted. Existing jobs keep first_discovered_at and the record's first_seen_at. Progress on the Sources page (state, pages, added, duplicates, expired skipped, updated time). The added counter is read from the table, so a killed run loses nothing; a stale "running" scan log is closed as interrupted on the next run. Migration phaseSRC2 is additive.
- jobs:first-import now includes jobicy and himalayas (aggregators: remoteok, remotive, jobicy, himalayas).
- Stale sweep (`jobs:expire`, default 60 days): expires jobs not seen for 60 days, and jobs whose every source record carries a past expiry. A job with any record that has no expiry stays active. Rows are never deleted. Search shows active jobs only; the job page shows the "no longer listed" note.
- Real run on throwaway DB jobhunter_src2 (live Himalayas, 1 s gap): 3 runs of 50 pages (one run was killed by my shell timeout at about page 49 and its cursor was correctly kept). 149 pages stored, 2,940 jobs added, 16 merged, 0 rejected, 0 expired in the feed (the API lists live jobs only). About 57 s per 50-page run. Run 3 started from the cursor saved by run 2 (proved in the log). The feed holds about 122k jobs = about 6,100 pages, so a full walk is about 15 days at 400 pages/day (4 runs x 100) or 30 days at the default 200. Not feasible in one go. Jobs updated mid-walk move to the front of the feed and can be missed until a later walk.
- Tests: Src2BackfillTest (7). Suite 595 passed (2896 assertions), single full run.
- Sources page table now sits in the scroll wrapper and the action column is wider, so the Continue backfill button is not clipped at 1440.

## SRC3 - corpus to candidate: import alerts, new-since-visit strip, category toggles
- Import alerts: after a successful source run that created, merged or refreshed jobs, `ImportAlerts::forRun` counts, per saved search, the active jobs the run created or refreshed that match its filters. It writes ONE in-app notification (count + link to the filtered /jobs list), database channel only, never email. Zero matches write nothing. At most one per saved search per 24 hours (`saved_searches.last_import_alert_at`). A failure inside the alerts is logged and never fails the import run. The older scheduled saved-search digests (daily/weekly, with their own email option) are unchanged.
- "New since your last visit" strip on /jobs: jobs whose first_discovered_at is after the user's previous visit, narrowed by the filters currently set. A visit is a page load more than 30 minutes after the last one, so a reload keeps the window. First visit shows a plain note, no count. Nothing new shows an honest empty line. Columns users.jobs_last_visit_at / jobs_prev_visit_at.
- Notification categories: toggles on /settings/notifications for saved search matches (new column notification_preferences.saved_search_matches), reminders (followup_reminders, covers follow-ups and interviews) and social (social_activity). The writer respects them (SavedSearchMatches::via; existing reminders/social already did), and the bell badge, dashboard count and the notifications list read `User::visibleNotifications()`, which hides kinds of a switched-off category. Stored rows are kept, not deleted.
- Fixed on the way: "Gulf &amp; Egypt Only" showed a literal &amp; on /jobs (label and note); the strip count uses thousands separators.
- Real seeded run (throwaway DB jobhunter_src2, live Himalayas, 5 pages): 100 new jobs; 2 candidates, 4 saved searches. Notifications written: 2 (Engineer roles: 31, Python: 9) for candidate A. Not written: 1 search with zero matches, 1 owner who switched the category off. A second call straight after wrote 0 (2 on cooldown, 1 zero, 1 opted out). Strip for candidate A, whose previous visit was set to an hour before the run: 3,040 new jobs.
- Tests: Src3AlertsTest (8). Suite 603 passed (2938 assertions), single full run.

## SRC4 - phone card layout for admin tables, markAllRead scope
- Every table with a header row becomes one card per row below 768px: first column is the card title, each other cell shows its column label above its value, buttons are full width at the bottom, no horizontal scroll (scrollWidth = viewport at 390 on Sources, Users, Audit log, Notifications, Settings, in Arabic). Done once, for all data tables (Sources, Users, Audit log, Plans, Invoices, Queue and Scheduler monitors, Source health, Analytics, Job intelligence, AI usage and the candidate plan invoices), by public/js/stack-tables.js (copies each header text onto its cells, re-runs on Livewire updates) plus one CSS block. Key/value tables without a header are unchanged.
- Audit log: empty state line instead of a blank page.
- markAllRead only marks the categories currently visible.
- Tests: two more in Src3AlertsTest. Suite 605 passed (2945 assertions), single full run.
- Not verified: a populated audit log in cards (the throwaway DB had no audit rows; the Users table proves the same mechanism).

## SRC5 - role names in Arabic, heading wrap
- Role names (users list select, user page select, role cell) go through __(); 'super_admin' added to ar.json. Filters, user page badge and sidebar already translated.
- Checked every h1/h2/h3 and page width at 390 in Arabic on 27 candidate and admin pages: no heading or page overflowed (employer/company returns 403 for the admin account, expected). Added overflow-wrap:anywhere on headings as a guard. I could not reproduce the clipped settings title.
- Suite 606 passed (2948 assertions), single full run.

## SEC1 - XSS pass
- Audit: every {!! !!} in views and app code listed. 16 are nl2br(e(...)) (safe), 2 are static translation strings, 1 is the static icon path table, 1 is the job description through HtmlSanitizer. No v-html, innerHTML or raw HtmlString anywhere.
- Found: HtmlSanitizer was a regex + strip_tags allowlist, which is the kind of sanitizer that breaks on malformed markup. Replaced with a DOMDocument parser that rebuilds from an allowlist (p, br, ul, ol, li, strong, b, em, i, h2-h4, blockquote), no attributes at all, script-like elements dropped with content, everything else unwrapped to escaped text.
- Tests (Sec1XssTest): 18 payloads through the sanitizer; formatting kept; hostile post body, comment, saved search name and notification, hostile job title/company/location/description from a feed on the job page and list, hostile message, company about/description/name. Each posts the payload and asserts it comes out escaped.
- Remaining in XSS: public profile fields (/p/slug) and employer company posts are only covered by code reading (they use nl2br(e())), not by a payload test yet.
- Suite 611 passed (3207 assertions), single full run.

## SEC2 - authorization by id swap
- Sec2AuthzTest (6): applications (move, archive, open another user's id -> 404, record unchanged), messages (third user cannot open, read or send; no row written), CVs (optimize 404; delete and makeDefault leave the CV untouched), saved searches (delete and setFrequency by id do nothing; not listed), notifications (not listed, not counted, markAllRead does not touch them), admin routes (candidate 403 on user detail, sources, audit log, users list; guest redirected; Sources component forbidden). Existing PhaseHSecurityTest already covers the admin RBAC matrix and CV read/download.
- No authorization defect found in these families.
- Not yet covered: employer company edit by a non-owner, post/comment edit and delete by non-author, profile endorse/recommend/block on another slug, API token scopes, company reviews moderation.
- Suite 617 passed (3235 assertions), single full run.

## SEC3 - uploads
- CV download route is now `signed` + auth + throttle; links come from Cv::downloadUrl() (10-minute temporary signed URL). Unsigned, expired, tampered and non-owner requests fail; a logged-out request to the plain storage path returns no bytes; the CV disk is private (storage/app/private).
- New ImageGuard (real finfo MIME must be jpeg/png/webp; no php/script/svg markers in the first 2 KB) on avatar, cover, company logo and cover. CV uploads refuse spoofed MIME, empty, svg, php, exe, fake docx, oversize; stored names are random.
- Tests: Sec3UploadTest (6). Caveat: UploadedFile::fake() guesses MIME from the filename, so the fake files do not prove Laravel's `mimes` rule; ImageGuard and PostMediaStore use real finfo and are what is tested.
- Deployment note: the web server must not execute PHP under /storage.

## SEC4 - abuse limits
- New Throttle helper: messaging 30/min, posts 10/10min, comments 30/10min, application tracking 30/min, AI calls 20/min per user, login 30/min per IP (on top of 5/min per email+ip). Login runs a dummy hash check for unknown emails so timing does not reveal the account.
- Already present: register, forgot (same answer for known and unknown), OTP verify/resend, 2FA, verify-email, CV upload, profile actions, search.
- Tests: Sec4AbuseTest (7), including identical errors and identical lockout message for an existing and an unknown email.

## SEC5 - headers and config
- SecurityHeaders gains Content-Security-Policy (self-only, object-src none, frame-ancestors self, base-uri/form-action self; 'unsafe-inline'/'unsafe-eval' stay for Livewire and Alpine, so CSP is defence in depth, not the XSS control) and HSTS only on HTTPS requests. Session cookie `secure` defaults to on when APP_ENV=production.
- .env is untracked and never in git history; .env.example has an empty APP_KEY.
- Tests: Sec5HeadersConfigTest (5).

## SEC6 - leftover authorization and XSS payloads
- Sec6LeftoverTest (9): payloads on public profile fields, experience, education, project, recommendation; employer company post/tagline/about; inbox message; non-owner company edit/post delete; non-author post delete (comments have no edit or delete action); block/recommend/endorse on self, private profile, unlisted skill, guest; API token isolation, no writes, inactive job 404; moderation by non-staff.
- API tokens have no scopes: the API is GET-only and returns the owner's own data.

## SEC7 - dependency audit, deploy checklist, first-run checklist
- `composer audit`: "No security vulnerability advisories found." `npm audit`: "found 0 vulnerabilities". Nothing upgraded.
- DEPLOY.md section 10: production checklist (APP_ENV, APP_DEBUG, APP_KEY, HTTPS redirect, SESSION_SECURE_COOKIE, HSTS, shared cache for multi-server, queue worker + restart, cron, DB grants, private CV path, audits, backups).
- Dashboard "Finish setting up" card: lists only what is missing (confirm email, headline, a CV, a saved search), each a link, each a real DB check; when all four are done it shows a one-line completion note. Unverified users are redirected away from /dashboard by the `verified` middleware, so the email line cannot appear today; it is kept for if that policy is relaxed.
- Tests: FirstRunChecklistTest (4). Suite 648 passed (3384 assertions), single full run.

## MATCH1 - matching that works without AI or a queue worker, explainable, tunable
- Found: the dashboard showed "Scored matches 0" because scoring only ran through the queue, and the cards showed English-only text saved at compute time. Target title, seniority target, cities, remote preference and salary floor were not used at all.
- Engine (MatchEngine v3): target titles with a synonym table (config/title_synonyms.php; a bare "engineer" is not a "developer"; Arabic role words included); target seniority beats the CV-derived level; city and country; workplace preference (remote/hybrid/onsite) with remote-restricted-to-other-regions detection; salary floor compared only with amount + currency + period on both sides (job period from posting text; USD/year estimate from the fixed rate table, labelled as an estimate), otherwise "Not computed" with the reason. A job that names fewer than 3 skills is scored out of 3. Fit gate: if title and skills both fail the score is capped at 39; if neither can be computed it is capped at 50; the card says so.
- Explainability: each criterion stores status (matched / partly / not matched / not computed) and a note CODE with parameters; sentences are built at view time, so Arabic and English both work. Shown on the matches card and on the job page ("How this job matches you").
- No queue needed: saving the profile, tuning page, CV upload/default/delete, first dashboard visit and the matches page score inline up to 3,000 jobs (MatchService::$syncLimit); above that the existing unique queue job runs, for bulk re-scoring.
- /matches/tune: target titles, skills, seniority, countries, cities, workplace, salary floor + currency + period; saving re-scores and shows real counts per band.
- Migration (additive): candidate_preferences.target_titles/target_seniority/salary_floor_period; job_matches.match_version/gate.
- Real run (throwaway DB jobhunter_match, 500 real Himalayas jobs from the SRC2 backfill, one fixture profile: Egypt, target "Backend Developer"/"PHP Developer", mid-level, remote, floor 3000 USD/month, skills PHP/Laravel/MySQL/Docker/REST API): scored in 0.27 s inline. Bands: 70+: 0, 50-69: 5, 30-49: 194, under 30: 301 (max 55, min 12). Unchanged refresh 0.004 s and 0 rows. Changing the target title to "Product Designer" re-scored in 0.26 s: 70+: 0, 50-69: 1, 30-49: 191, under 30: 308. Top five were real software roles. Criteria that could not be computed on those 500 jobs: salary 361, seniority 236, experience 254, employment type 500 (no candidate preference set), skills 41.
- Tests changed on purpose: Phase4MatchingTest salary test now requires stated periods; StalledWaitTest forces the queued path; QueryBudgetTest now measures first visit (<=36) and steady state (<=24) separately.
- Tests: Match1TuningTest (18).

## MATCH2: salary parsing and a corpus-built skills dictionary

- Salary: new `SalaryParser`. It reads an amount only with an explicit currency (code or symbol; a bare "$" only with evidence: field currency in a dollar family, or country United States) and an explicit period next to the amount or in a salary sentence. Handles 120k, 120,000, 45.000, ranges, "up to", "from", "$80/hr-100/hr". Rejects bonus, stipend, funding, revenue, million/billion, two conflicting figures, values outside per-period sanity bounds, "negotiable". Annualises hour x2080, day x260, week x52, month x12 (stored with the fx rate, source and date as before).
- Period for a source's own figures (`SalaryNormalizer`): same amounts with a period in the text, else a period stated in a salary sentence, else the source's documented default. Himalayas documents `salaryPeriod` defaulting to annual and the adapter keeps only annual salaries, so jobs whose every source record is Himalayas get year, basis "source" (`config/fx.php` `annual_only_sources`). The old rule took "annual" or "monthly" from anywhere in the text; that is gone on purpose.
- Additive migration: `salary_text_min`, `salary_text_max`, `salary_text_currency`. Source fields are never overwritten.
- Matcher: reads source or text figures; "from X" counts only when X already reaches the floor, otherwise "Not computed" (new notes, ar.json translated). Engine VERSION 5.
- Skills: 22 canonical skills and a few aliases added from the 500 real job texts, each kept only if in at least 5 jobs of at least 5 companies, reviewed by hand. Rejected on purpose: cloud, automation, bi, rag, unity (product name), mlops, helm, hadoop and others below the threshold.
- Real run, same 500 Himalayas jobs (`jobhunter_match`, throwaway): matcher salary criterion computed 139 -> 217 (unknown 361 -> 283); jobs with a usable USD/year figure 139 -> 234 (17 of them from text). Jobs with fewer than 3 named skills 141 -> 102 (zero skills 41 -> 30). Bands 70+/50-69/30-49/under 30: 0/5/194/301 -> 0/7/217/276 (max 57, min 12).
- Tests: `Match2SalaryTest` (5). Full suite 671 passed, 3690 assertions.
- Not done: 283 jobs still have no computable salary (most state none; no guessing). Bare "$" with no evidence stays not computed. Non-English postings are not parsed. Currencies outside `config/fx.php` get a period but no USD figure.

## MATCH2 follow-up: Arabic plurals, salary units, sidebar footer

- Plurals: Laravel's selector already knows the six Arabic forms (zero, one, two, 3-10, 11-99, 100+), but the ar.json strings had two. Every `trans_choice` string used in views or classes now has six forms (22 strings, several that had no Arabic at all). New test scans the code for every trans_choice key and fails if one lacks six forms, and renders 0, 1, 2, 3, 11, 100, 500 for matches, scored jobs and companies. The "years" in the experience note now uses the plural of the real number ("سنة واحدة", "سنتان", "3 سنوات", "11 سنة").
- Salary note: the engine stores the numbers, the currency code and the period; the sentence is built when shown. Arabic names the currency and period (دولار/سنة, جنيه مصري/شهر) and wraps each number in a left-to-right isolate so bidi cannot reorder it. English keeps "USD/year". Digits stay Western, as everywhere else on the site. Engine VERSION 6.
- Sidebar: the plan chip passes the plan name through translation (Free, Pro, Premium in ar.json). The account name keeps its start and ends with an ellipsis in RTL; the log-out button is icon-only with an accessible label.
- Tests: Match2ArabicTest (5). Full suite 676 passed, 3753 assertions.
- Not done: other `__()` strings that embed a count in a sentence without trans_choice (none found in match, jobs, companies or notifications views; I did not audit every admin view). Plan names other than Free, Pro, Premium would show in English until added to ar.json.
- MATCH2 follow-up 2: the skills sentence ("1 of 17 skills ...") now passes the real total through the plural selector ("17 مهارة", "مهارتان", "3 مهارات"), tested in Match2ArabicTest. The top bar brand stays on one line on phones. The stored strengths/weaknesses text in MatchEngine::notes is English-only, built with a static word, and not shown in any view; left as is.

## 2FA recovery codes

- Ten single-use codes (`abcde-fghjk`) are made when 2FA is confirmed and shown once. Stored only as HMAC-SHA256 (APP_KEY) in `two_factor_recovery_codes`; a used code is marked in one atomic update, so it fails the second time. Regenerating needs the password, is rate limited, and replaces the whole set (the old set stops working). Turning 2FA off deletes the codes.
- The login challenge has an "I lost my device" link that switches to a recovery code input. It uses the same rate limiter as the authenticator code. Use and generation write audit rows (`auth.2fa_recovery_used`, `auth.2fa_recovery_generated`). After use the dashboard says how many codes are left (translated, six Arabic plural forms; stronger warning at zero).
- On phones the sign-in language switch now sits above the brand instead of covering it.
- Tests: `TwoFactorRecoveryTest` (9, incl. the welcome-line name isolation): used code fails, regenerate kills the old set, wrong password, no 2FA gives 403, disable clears, rate limit, Arabic strings. Full suite 686 passed, 4089 assertions.
- Not done: no email when a code is used; no download/print button for the codes; users who enabled 2FA before this change must generate their set themselves (the Security page tells them).
- Welcome line: the display name is wrapped in <bdi> (escaped), so the Arabic comma stays on the Arabic side for Latin and Arabic names (tested with both and with HTML in the name).

## INTL1: German and French salary and skills parsing

- Salary: new `SalaryParser::suffixMentions` reads amount-then-currency figures ("52.000€", "45 000 € brut par an", "45k€", "zwischen 52.000€ und 85.000€ / Jahr", "20-40€/h", "ab", "bis zu", "à partir de", "jusqu'à"). Number format follows the documented convention for both countries (decimal comma; dot in DE, space in FR between thousands; Wikipedia "Decimal separator", table row for Germany and France). Period words: Jahr/Monat/Stunde/jährlich/monatlich/p.a., an/mois/heure/annuel/mensuel, plus "Jahresgehalt", "Salaire annuel/mensuel". Currency and period must both be stated; no period means no figure (same rule as English).
- Rejected on purpose: Bonus, Prämie, Gutschein, Sachbezug, Urlaub, Zuschuss, Provision, Spesen; prime, chèque, ticket, remboursement, intéressement, mutuelle, frais, millions. Example: "Nettolohnoptimierung mit monatlichen 50,00€ Sachbezugsgutscheinen" gives nothing.
- Skills: German/French aliases only where the EU ESCO classification (ec.europa.eu/esco/api, queried 2026-12-04) gives the German/French label of the same skill: communication, project management, agile, teamwork ("in Teams arbeiten", "travailler en équipe"), adaptability, time management, stakeholder management, data analysis, AI. Leadership, problem solving, negotiation, presentation, mentoring, machine learning, testing and web development had no matching ESCO label, so they stay unknown in German/French text (a test pins that "Teamfähigkeit", "Führungsstärke", "négociation" yield nothing). Technical names (PHP, Docker ...) are language-neutral and already matched.
- Tokenizer fix found on the real data: letters outside a-z used to split words, so Portuguese "excelência" produced a false "excel" skill. Tokens are now Latin letters or digits (so CJK text next to English words does not glue to them), unicode spaces are normalised, apostrophes split (French elision), phrases up to 5 words. MatchEngine VERSION 6 -> 7 so stored matches recompute.
- Real data, same 500 Himalayas jobs (`jobhunter_match`). Language is guessed from stopword counts (rough): 7 German, 2 French, 491 other. Before -> after: jobs with a normalised salary 239 -> 240 (German 3 -> 3, French 0 -> 0, other 236 -> 237); jobs with no skill found, German/French 1 -> 0; jobs with fewer than 3 skills 102 -> 103 (the five Portuguese jobs that lost a false "excel" from "excelência", one German job gained "project management"); the three German tax-clerk jobs now take the period from their own text ("/ Jahr") instead of the source rule, same yearly figures. 11 of 500 jobs changed in total; the 489 others are identical.
- Tests: `IntlParsingTest` (7). Full suite 693 passed, 4132 assertions.
- Not done: the sample is tiny (9 German/French jobs), so these numbers prove no regression, not coverage. No German/French seniority or years-of-experience parsing. Swiss "Fr."/CHF is read but untested on real text. The new hourly figure (a part-time tutor, 20-40 EUR/h) is annualised with the existing 2080 h convention, which overstates part-time work.

## ADM-DATA1: staff access to a candidate's personal data, with audit

- Admin user page (`/admin/users/{user}`): email, profile line, applications and posts are hidden. Name, status, role, join/login dates and the counts stay visible. "Show personal data" needs a written reason (10 to 500 characters). The audit row `admin.user_data_viewed` is written BEFORE the data is read: actor, subject user, reason, sections shown (contact, profile, applications, posts), IP, correlation id. "Hide personal data" locks it again; looking again needs a new reason and writes a new row.
- The unlocked flag is a Livewire Locked property, so the browser cannot flip it (tested). Staff only (route `staff` middleware plus `viewAny`); candidates get 403 on the page and on the Livewire call. Opening another person starts locked.
- No bulk access: there is no list or export of personal data. Unlocks are limited to 20 per hour per staff member. The Users list, AI credits, plans and invoices pages show masked emails (`d*****@example.test`); search still finds a person by the email they give support, but never prints it.
- The page's "Staff actions on this account" list shows who looked and why; the audit log page has a Reason column.
- Tests: `StaffDataAccessTest` (10): hidden by default, reason required and refused unlocks write nothing, row content, re-lock needs a new reason, locked property, candidate 403 and per-account lock, rate limit, masked list, Arabic keys. `UserManagementTest` detail test now unlocks first. Full suite 703 passed, 4193 assertions. Dates and the place on the user page are isolated (bdi) so Arabic sentences keep them whole.
- Not done: an unlocked page stays unlocked across later actions on the same open page (it is one logged view, not one row per Livewire request); a reload locks it. Staff can still read emails in the exports of other tools (none exist today). Candidates are not told when staff viewed their data. The reason is free text, not a ticket-id check.

## I18N-ADM1: plan names and counts in sentences

- Plan names on the admin Plans and Invoices pages (table, assign dropdown, subscriptions) now go through `__()` (Free/Pro/Premium already in ar.json) instead of printing the plan code or raw name; the code stays visible as a left-to-right isolate on the Plans table.
- Counts written into sentences now use `trans_choice` with six Arabic forms: source run limit (admin), analytics "Signups, last N days" (admin), saved-search limit, API token limit, "Posted with N attachment(s)", company "Published with N attachment(s)", the login code "expires in N minute(s)" email line, "See all N jobs", and the first-import message. English was wrong for 1 in several of these ("1 attachments", "1 real jobs"); now correct. The old keys were removed from ar.json and replaced.
- Tests: `AdminI18nTest` (3): Arabic forms 1/2/4/12 and English 1/2, plan name shown in Arabic, and a code scan that fails if any `__()` puts `:n`, `:days` or `:min` into a sentence without `trans_choice` (MatchNotes excluded: its `:min` is a score divisor). Two old tests updated for the correct singular. Full suite 706 passed, 4222 assertions.
- Not done: raw status words on admin tables are still printed as stored (subscription/invoice status, moderation/verification status, scheduler status, application stage, "yes"/"no" in job intelligence, company-review source/status). Those are enum values, not counts or plan names, so I did not touch them in this step. The code scan only catches the `:n`, `:days`, `:min` placeholders; a count under another placeholder name would need a human to spot it.

## I18N-ADM2: enum status labels

- `App\Support\Labels`: one label set per stored word (subscription, invoice, content report, employer verification, scheduler run, source run outcome, company review status and source, AI call outcome, AI error kind) plus application stage and yes/no. Views ask for the label; it is translated at view time. A word outside the set shows "Unknown", never the raw value. English labels are capitalised words ("Finished", "Rate limited"); stored values are unchanged.
- Applied on the admin Plans, Invoices, Moderation, Verifications, Scheduler, Job intelligence, Company reviews, AI usage and User detail pages.
- Tests: `StatusLabelsTest` (4): every word and every application stage has an Arabic label that differs from the English and the raw word; the sets cover every value the services write; a scan fails if any admin view prints `->status`, `->outcome`, `->stage`, `->error_kind` or a literal yes/no directly; the real Plans page in Arabic shows the translated status and plan. Three older tests updated to the capitalised labels. Full suite 710 passed, 4402 assertions.
- Not done: the AI usage page still prints the feature name and provider/model as stored (`feature` is a code such as cv_analysis); candidate-facing pages were not scanned, only admin views; the set lists are checked against what the code writes today, a new status added later needs a label (the scan catches a raw print, not a missing set entry).

## I18N-SCAN: stored words removed from candidate, employer and the last admin views

- New label sets in `App\Support\Labels`: job status (active, closed, expired), AI run status (queued, running, ok, failed, not_configured), interview kind (phone, video, onsite, take_home), interview outcome, application event type, source status, credentials status, health check name, moderation report type, English level, remote preference, relocation, workplace, employment type, experience level. Every English label has an Arabic translation; a word outside the set still shows "Unknown", never the raw value.
- Candidate pages: job detail (workplace badge and row, job type, level, the expired notice, "not stated by the source" for a missing date), jobs list workplace badge, company detail workplace, match tuning, the profile form's option lists, public profile English level, my-plan invoice status, dashboard interview kind and analysis-history status, applications interview kind and outcome, and the application history line (a stage change now reads as a translated sentence with the two stage labels). CV review and CV optimisation status.
- Employer pages: job status chip and workplace, on the dashboard and the jobs list.
- Admin pages that still printed raw words after I18N-ADM2: source status and credentials status (Sources and Source monitoring), health check names and OK/attention, moderation report type. The moderation page is one of the pages I will screenshot next, so its type would have shown as "Post" in English inside an Arabic page.
- Tests: `StatusLabelsTest` now 6 tests. Every word in every set has an Arabic label that differs from the English and the raw word; the written-value map covers all the new sets; the raw-value scan now covers candidate, employer, social, messaging and public views as well as admin (it allows a value inside an attribute such as `data-status`, which is not shown to a person); and a real Arabic job page shows the Arabic workplace, job type and level with none of `remote`, `full_time` or `senior` anywhere in the HTML. Two older tests updated for the capitalised labels (`Missing`). Full suite 712 passed, 4721 assertions.
- Not done: the AI usage page still prints the feature code (`cv_analysis`) as stored; that is the next item on the list. Free-text values (a job's own `location`, a report's `reason`, a CV's `label`) are the user's or the source's words and stay as written. A stored word added to a column later needs a set entry; the scan catches a raw print, not a missing set entry.

## I18N-AI3: AI feature names instead of the stored code

- `Labels::SETS['ai_feature']` is `AiFeatures::LABELS` itself (ats_ai, skills_gap, interview_prep, application_assist, rerank), so there is one list of features and one place to label them. The Arabic names: مراجعة ATS بالذكاء الاصطناعي، خطة سد فجوات المهارات، التحضير للمقابلة، مساعد التقديم، إعادة الترتيب بالذكاء الاصطناعي.
- Admin AI usage page: the "Recent requests" line printed `ats_ai` as stored; it now shows the label. The "Features (30 days)" card and the System settings credit costs now go through the same set instead of reading `AiFeatures::LABELS` with a raw-code fallback.
- Candidate pages: the AI tabs on a job page and the plan's feature list (My plan and the plan comparison) use the same set, so a plan that lists `ats_ai` shows the Arabic feature name.
- A feature code that is not in the list now shows "Unknown" rather than the code, the same rule as every other set. The only row this affects today is the `check` feature the e2e seeder writes into ai_usage_logs; production rows use the five real codes.
- Tests: `StatusLabelsTest` now 7. The new test inserts a real `ai_results` and `ai_usage_logs` row, loads `/admin/ai-usage` as an Arabic super admin, and asserts the Arabic feature name is there and `ats_ai` is nowhere in the HTML. Full suite 713 passed, 4749 assertions.
- Not done: provider and model names stay as the provider wrote them (they are identifiers, not labels). No new feature codes are labelled automatically if one is added to `AiFeatures::LABELS` later; the label test fails on a missing Arabic name, so that is caught, not silent.

## I18N-SHOT1: what the admin screenshots exposed, fixed

Screenshots of the four admin pages on a seeded throwaway database (`jobhunter_match`, staff user `staff-shot@example.test`, locale ar) at 390 and 1440 in RTL. Reviewing them found real defects, fixed here:

- Admin Plans: the feature list printed the stored codes (`ats_ai`) and the words `all` and `not set yet` were raw English. Now the AI feature label set, `__('all')` and `__('not set yet')`.
- Admin Invoices: `not set` for an empty amount was raw English; now `__('not set')`.
- Scheduler monitoring: dates were `toDateTimeString()` (ISO, reordered by RTL, and untranslated), durations read `ms 16500` and commands read `--kind=daily` first because they were not isolated. Dates now use `Dates::format` inside a `bdi`, durations and commands are isolated LTR, and `never recorded` is translated. The two tables get `table-wrap` + `stack`, so they stack at 390 instead of overflowing.
- Moderation: the reporter's name is isolated in a `bdi` so it stays whole inside the Arabic sentence, and the date keeps its time marker on one line.
- `public/css/app.css`: `bdi[dir=ltr]{white-space:nowrap}` meant a long command could not wrap inside a table cell, so it was clipped at 390. Two rules added: `.table td code` and `.table td bdi[dir=ltr] code` may wrap.
- Tests: full suite 713 passed, 4749 assertions (no test asserted the changed strings in English, and English output is unchanged).
- Screenshots (Arabic, RTL, from this committed build): `admin-plans-ar-{390,1440}.png`, `admin-invoices-ar-{390,1440}.png`, `admin-moderation-ar-{390,1440}.png`, `admin-scheduler-ar-{390,1440}.png` in /downloads.
- Not done: the seeded database has no price on any plan (by design) so every invoice amount reads "غير محدد". The scheduler's own cadence strings (`every 30 seconds`, `daily 03:30`, `Mondays 08:00`) and command names stay in English as configuration identifiers, as do the stored error messages (`HTTP 429 from the source`). The screenshots show two open reports; the hidden and dismissed ones are behind the status filter. Full-page captures at 390 need the viewport set to the page height before the shot: with `fullPage: true` the sticky sidebar makes Chrome capture a narrower, clipped image (210px and 290px wide in two attempts).

## I18N-SHOT2: durations and one wording fix on the scheduler page

- The duration column printed the stored milliseconds (`16500 ms`). It now goes through `App\Support\Durations::format`, which rounds and writes the unit in the reader's language with the project's six Arabic plural forms: 16500 -> "17 ثانية" / "17 seconds", 90000 -> "دقيقتان", and hours above that. A test pins both languages.
- "لم يُسجَّل أي تشغيل" became "لم يُسجَّل تشغيل", one clear phrase, on the two scheduler tables.
- Screenshots re-taken from this build at 390 and 1440 (all four pages) and inspected. Full suite 714 passed, 4762 assertions. One older test updated for "87 milliseconds".
- Not done: the cadence strings and command names stay as configuration identifiers.

## SRC-TERMS: what each source allows for public job pages (research note, no behaviour change)

Read on 2026-12-04. Public pages and JobPosting structured data are two separate permissions; a source can allow the first and refuse the second.

- Remotive (remotive.com/api-documentation): sharing its jobs is allowed if you link back to the Remotive URL and name Remotive as the source. It is explicitly forbidden to submit Remotive jobs to third-party sites "including but not limited to: Jooble, Neuvoo, Google Jobs, LinkedIn Jobs"; listings are delayed 24 hours so they are attributed to Remotive, and showing them to collect signups is a breach. Public pages: yes with attribution. JobPosting structured data: no (Google Jobs is named).
- Remote OK (remoteok.com/api, the `legal` field of the feed itself): link back with a follow link (no nofollow) and name Remote OK as the source, or access is suspended; the logo needs written permission, the name does not. Public pages: yes with attribution. Structured data: not addressed in what I read.
- Himalayas (himalayas.app/api): jobs may be shown on your own site or app without asking, provided you use the `applicationLink` unchanged, show a visible link to Himalayas as the source, do not pass the jobs on to aggregators "including through feeds or JobPosting structured data", and remove expired jobs. Public pages: yes with attribution. JobPosting structured data: no.
- Jobicy (jobi.cy/apidocs): the public API is free for job discovery products, research tools, community sites and dashboards; every response carries an attribution reminder to credit Jobicy and link to the source; a commercial key is optional and only changes whether `url` is the ATS link. Public pages: yes with attribution. Structured data: not addressed in what I read.
- Arbeitnow, Greenhouse, Lever, USAJOBS, Jooble: unverified. arbeitnow.com/api/job-board-api returns the JSON feed rather than terms; jooble.org/terms and greenhouse.io/terms-of-service returned empty bodies; developer.usajobs.gov/guides/terms-and-conditions returns an error page; Lever's public terms of service is a customer subscription agreement and does not cover the public postings API. These stay off public display until their terms are read.
- Consequence for the JobPosting markup: two of the four verified sources rule it out for their jobs, so the markup cannot be emitted from the source list as it stands. It has to be tied to a per-source permission, not to the public page.

## SEC-RC-MAIL: the account owner hears when a recovery code is used

- New mailable `App\Mail\RecoveryCodeUsed`, sent to the account owner the moment a two-factor recovery code signs in (the same place the `auth.2fa_recovery_used` audit row is written). It carries the time, the IP address, how many codes are left, and one line telling them to change the password and generate a new set if it was not them. It names nobody else and contains no secret.
- The mail is rendered in the owner's language (`users.locale`), with HTML and plain-text parts. Arabic is right to left. The remaining-codes line is a proper plural in both languages (`بقيت 9 رموز استرداد`, `بقي رمز استرداد واحد`, `Recovery code left: 1`), so `lang/en.json` now exists with that one key.
- A mail failure cannot undo a sign-in that already happened: the send is wrapped and the exception is reported, not thrown at the login.
- Tests: `RecoveryCodeEmailTest` (2). The mailable renders in English and Arabic with the IP, the Arabic month, the right plural and `dir="rtl"`, and a null IP reads "غير معروف"; a real recovery-code sign-in through `TwoFactorChallenge` sends exactly one message to the owner with the correct remaining count. Full suite 716 passed, 4782 assertions.
- Not done: mail is on the `log` driver today, so nothing leaves the server; this starts working the moment SMTP is configured. Nothing is queued, so a slow SMTP server would slow that one login. No test covers an SMTP failure beyond the try/catch.

## SRC-PUB1: public job pages with attribution (item 1)
- New logged-out page `/listing/{job}` (route `public.job`). It renders only when the job is active, is not employer-posted, has at least one source record, and every source has `public_visible`. Otherwise 404 (expired jobs are removed, as the Himalayas terms require).
- `public_visible` is on for Remotive, Remote OK, Himalayas and Jobicy only (migration `2026_12_06_090000`, plus SourceSeeder for new installs). The other five stay off. Nothing was enabled or scheduled.
- Attribution: source name linked to the stored original listing URL. Links are plain follow links (no nofollow), which Remote OK requires. The apply button uses the stored record `application_url` unchanged (Himalayas rule).
- JobPosting JSON-LD: generator built, gated by new column `sources.structured_data_allowed` (default false, false for all rows). Remotive and Himalayas forbid it. Remote OK: only its API `legal` text was found, with no clause on structured data. Jobicy docs: no clause found by search of the fetched page. Because the page sends users out to apply, and silence is not permission, both stay false. No source emits markup today.
- Tests: attribution per source, no ld+json for any source without the flag, 404 for non-public, expired and source-less jobs, the generator with a fake allowed source (real values only, no salary or date when absent). SeoTest default-private test updated to the decided four.
- Not done: employer-posted jobs have no public page (not source-attributed, decision pending); no sitemap.
- Suite: 722 passed, 4825 assertions.

## SEC-VIEWNOTICE: the candidate is told when staff open their data (item 3)
- `StaffDataAccess::unlock` now notifies the account owner after the audit row is written: `StaffViewedYourData` lists the sections viewed and the reason staff gave. It never carries the staff member's name, email or id.
- In-app: a database notification shown in the Notifications list, with the unread badge on the next page load after login. Email: a notification mail on the configured driver (`log` here, no SMTP).
- Toggles (user decision): the in-app notice is a security record and is always written, it ignores `channel_database`. The email follows `channel_email`. A user can turn off the mail but cannot hide the notice.
- Arabic and English tested. The reason text is shown to the owner as the staff member typed it.
- Not done: no login-time popup (the unread badge and list are the in-app signal); no notice for staff views that happen before this commit.

## SEC-TICKET: optional ticket reference on staff data views (item 4)
- The unlock form keeps the required reason (10 to 500 characters) and adds an optional "Ticket reference" (max 60 characters; letters, numbers and - _ # / . and spaces; anything else is refused and writes nothing).
- It is stored in the audit row metadata (`ticket`) only when given, and shown in the "Staff actions on this account" list and on the audit page. A ticket alone does not unlock.
- It is not included in the notice to the candidate (not asked for).
- Tests added for: reason still required, no ticket stored when empty, trimmed ticket stored, shown in both lists, junk and over-length refused with no audit row. Arabic keys added.

## ENV-CHECK: ffprobe and Docker (item 5)
- ffprobe: present on this box now (`/opt/instinct/media/bin/ffprobe`, version 8.1.3, on PATH; ffmpeg too). An older note in this file says there was no ffprobe; that is out of date for this box. The app still does not use it, so video checks remain container type and size only.
- Docker, docker-compose, podman: not found. The compose file has still never been run.
- DEPLOY.md section 11 now lists the exact commands and expected results for both, marked UNVERIFIED.

## MEDIA-VIDEO1: real video validation on upload
- Every uploaded video is probed with ffprobe (`App\Services\Media\VideoProbe`, no shell, 10 s timeout) before anything is stored. Refused: not a real video of the claimed type (container name must match the MIME), no video track, no readable length, longer than 120 seconds, frame larger than 1920x1080 (either orientation). Limits live in `config/media.php`.
- Fail closed: if ffprobe is missing, exits non-zero, cannot parse the file or times out, the post's media is refused and nothing is written. ffprobe path: `FFPROBE_PATH` (default `ffprobe` on PATH).
- Stored per video: `duration_ms`, `width`, `height` (new nullable columns on `post_media`, additive migration). Images and older videos have null.
- Tests: real 1 s MP4 and 2 s WebM made by ffmpeg are accepted with probed values stored; a text file named .mp4 and the old header-only fake are refused with nothing stored; too long and too large refused (limits lowered in config for the test); missing and broken ffprobe refuse the upload. The tests skip with a message if ffmpeg is absent.
- This fixes the earlier limit "duration and codec are not inspected". Still not done: no transcoding or re-encoding, EXIF/GPS in photos is untouched, codec is stored by ffprobe but not restricted, rotation metadata is not applied to the size check.
- The earlier line "no ffprobe on this box" was out of date; ffprobe is at /opt/instinct/media/bin/ffprobe on this box.

## GX1: Graphite tokens as the single source (design step 1)
- Added `public/css/graphite-tokens.css` (the design agent's token file, unchanged: dark default, `html[data-theme="light"]` overrides, `[dir="rtl"]` Arabic scale), `design/graphite-tokens.json`, the motion spec, the contrast report and the demo reference css under `design/`.
- `app.css` `:root` is now an alias layer: every old name (`--bg`, `--surface`, `--ink`, `--accent` ...) points at a semantic token. The two copied dark blocks and the landing dark overrides are gone. Light and dark both come from the token file; `public/css/graphite-system-theme.css` (generated by `scripts/build-system-theme.py`) repeats the light values for "follow the OS".
- Contrast fixes from the audit are in the token file: dark muted text `#8b91a3`. A test pins it and fails if the old value comes back.
- Fonts self-hosted in `public/fonts` (Inter Variable latin and latin-ext, IBM Plex Sans Arabic 400-700, OFL licences beside them) via `public/css/fonts.css`. The family is the `--font-sans` token. No CDN.
- Found and fixed four custom properties used in `app.css` but defined nowhere (`--brand`, `--card`, `--primary`, `--soft`, each with a light fallback that would have painted white boxes on dark) plus the `--primary` fallback on the notifications page.
- New `GraphiteTokensTest`: every `var(--x)` in the CSS and views is defined, the system theme matches the light block, the stylesheet order, fonts exist with licences, no CDN.
- Still literal after this step: the 92 hex values and 122 inline styles (next step), the sidebar and landing gradients, the icon set, the motion.

## GX2: literal sweep (app.css and Blade)
- app.css has no hex and no rgba literals; colours come from tokens (scrim, own chat bubble and language switch now use tokens).
- Inline style attributes in Blade reduced to 6: two dynamic progress widths, two dynamic cover images, two in the recovery-code email (email clients need inline styles, colours still literal there).
- Active nav uses accent-soft with a start-edge bar; buttons flat; avatars flat accent.
- Not done: screenshots of this state not yet reviewed in all themes and directions; no test yet guarding against new hex in views.
- Suite: 735 passed, 5010 assertions.

## GX2b: review fixes
- Screenshots now come from `php artisan e2e:seed --real`: 500 real jobs copied read-only from the dev DB into the TEST DB (fixture jobs dropped first). No Fixture/Filler rows in any image.
- Profile completion now counts a CV (12 parts, was 11), so it agrees with the "Upload your CV" setup step. The "Complete your profile" link shows only below 100%.
- Jobs search placeholder shortened to "Search title or company" (AR updated) and the field spans two columns.
- Progress bar is a single accent fill; the token file does not specify a bar gradient (its brand gradient is for rings, logo and avatars only).
- Not done: the 390px width of the jobs filters was not shot in this pass.
- Suite: 735 passed, 5010 assertions.

## GX-TOK2: contrast-audit tokens
- Dark `--color-accent-primary-hover` is now #5252e8 (5.63:1 with white); light stays #3d3dcc. New `--color-border-field` (dark #6d7388, light #767c90), applied to inputs, selects, textareas and checkboxes.
- Focus ring is `2px solid var(--accent-hi)` offset 2px (accent-hi = the accent text token). Forced-colors fallback added.
- Hero and cover gradients moved into tokens (`--surface-hero`, `--surface-cover`, defined in graphite-tokens.css from the Graphite tokens, so dark, light and system follow). No gradient literals left in app.css except the 3px job-card edge.
- design/graphite-demo-reference.css, admin-reference.css and the contrast notes added for reference. Graphite tokens json hover updated.
- Not done: row actions on :focus-within belong to the admin tables (no row-action pattern exists in the app yet); will land with the admin work. Radios are still the browser default (the app has none in use).
- Suite: 735 passed, 5011 assertions.

## SEED-GUARD: fixture commands cannot reach production
- e2e:seed and e2e:new-job share a `TestDatabaseOnly` guard that THROWS when APP_ENV is production, or when the environment is not testing or the database is not jobhunter_test. They are hidden from `artisan list` outside testing.
- The real-job copy re-checks the guard, inserts without INSERT IGNORE, and throws if any copied row is missing afterwards.
- Tests: FixtureCommandsGuardTest (4). Suite: 739 passed, 5021 assertions.
- Not done: nothing prevents someone from setting APP_ENV=testing on a production host with a database named jobhunter_test; the database-name check is the second lock.

## WALK1: role walkthrough fixes (candidate and admin)
- Walked as a person: register, verify (link read from the mail log), login, CV upload, profile, search, filter, save search, save job, mark applied, applications, notifications, Arabic, light theme, 390px; admin: all 22 routes, suspend with and without reason, reinstate, assign plan, retry failed job, hide reported post.
- Fixed: job-type filter listed raw source strings as many "Unknown" options (only canonical values are offered now); HTML entities printed literally inside translated strings (KB ·, Review & correct, arrows, Brønnøysund, notification title quote, Gulf & Egypt); four stalled-notice blocks printed raw `{ __(...) }` code.
- Guard test: WalkthroughRegressionTest (2 tests). Suite: 741 passed.
- Not done: see the walkthrough report (missing flows listed for the user, no product decisions made).

## WALK2: nav and small fixes from the walkthrough
- Employer link only for staff and accounts that own or belong to a company. Settings pinned in the sidebar footer (visible at 390). Moderation added to the admin nav. CV list and review dates use Dates::format. /cvs shows the stalled notice for a stuck "Processing". Admin lists keep their ISO dates on purpose (tests pin them).
- Dashboard query budget 24 to 25 (one exists() for the employer link). Suite: 741 passed.
- Open: nobody can reach "create a company" now unless they already have one (employer entry point needs a decision). Dates are shown in UTC app-wide (config app.timezone); a display zone needs a decision.

## WALK3: settings walk
- Walked on throwaway accounts: wrong and right password change, email sign-in codes on and off, 2FA setup (wrong code rejected, right code enables and shows 10 recovery codes once), sign-in with authenticator code, with a recovery code, the same recovery code refused, turn off 2FA (wrong then right password), data export (no password hash in it), API token create, use (200), revoke (401 after), delete account (wrong password refused, right password deletes, sign-in then refused).
- Fixed: the turn-off-2FA form shared a field with change password (typing one filled the other); security messages were not translated.
- Suite: 742 passed.

## WALK4: employer link back for everyone, Arabic review list
- Employer link shown to every account, labelled "Hire on this site"; dashboard query budget back to 24. design/arabic-unreviewed.md started.

## NORM1: job types
- Arbeitnow now goes through Normalizer::employmentType (it stored raw strings). Normalizer learns vollzeit, teilzeit, befristet (fixed term = contract), freiberuf, praktik. Permanent, unbefristet, CDI, Mid, Experienced, Student, Stage stay NULL/unmapped on purpose (contract length or seniority, not a type).
- Backfill command jobs:normalize-employment-type (dry-run flag). Run once on the dev DB: 129 rows changed, 115 left raw. Active jobs now: 974 canonical, 115 raw, 2895 NULL. The NULLs are a source limit (Greenhouse, RemoteOK and USAJobs give no type).

## TZ1: per-user display zone
- Additive migration users.timezone (nullable). NULL = not chosen: the app zone (UTC) is used and Appearance says so. Stored times stay UTC.
- Registration sends the browser zone as a hint; it is checked against DateTimeZone::listIdentifiers() and dropped if unknown. Appearance has a zone select (validated). Dates::format renders in the signed-in user's zone, so the admin lists show the admin's own zone. Tests that pinned ISO updated.
- Not set for existing accounts: they stay NULL until they choose. Nothing is guessed per render.
- Suite: 747 passed.

## EMP1: employer walk
- Walked: create company, post job (validation shown), job visible on /jobs, candidate tracks it and moves it to Interview, employer sees an anonymous "Candidate #1" with the stage, close removes it from /jobs, reopen brings it back, 390px has no overflow on the four employer pages.
- Fixed: post form shown to an account without a company (it ended in a raw 403); company form showed errors only for the name; job type and workplace options were lowercase raw words; "Open" link untranslated. DST boundary test added (Europe/London).
- Suite: 750 passed.

## EMP2 - edit a posted job, applicants redirect
- Employers can edit title, location, workplace, type, salary, URL and description of their own company's posted jobs. Same row: id, applications and status stay. Authorization is company-scoped; another company's job id finds nothing.
- `/employer/candidates` redirects an account without a company to `/employer` (was a raw 403).
- Not done: employer stage control and "Mark as applied" pipeline behaviour (waiting on the user).
- Full suite: 752 passed, 5074 assertions.

## EMP3 - polish on the employer pages
- Mobile 390: posted-job row stacks (title and meta, then actions underneath).
- Number inputs in the employer form hide the spinner, so "Salary from" and "Salary to" look alike.
- Sidebar link reads "Your postings" once the account has a company; "Hire on this site" stays for accounts without one.
- Cost: one extra query per page for that label (EmployerAccess::hasCompany). Dashboard query budget moved 24 -> 25 for it.
- Full suite: 753 passed, 5077 assertions.

## MSG1 - messaging walk fixes
- Inbox cards are left-aligned like the thread (the global button rule centred them).
- Test: a third party calling `open()` with another pair's conversation id, or a missing id, gets 404, sees nothing and marks nothing read.
- Full suite: 754 passed, 5082 assertions.
- Not done: report-message flow and admin moderation walk; company pages walk; realistic seed names.

## REP1 - report flow walk
- Defect: the report box (message, feed post, feed comment) collapsed after every submit, so a rejected empty report showed no error. The box now stays open while its own error exists. Test added.
- Walked and working: empty report rejected, valid report confirmed, repeat report on the same message does not create a second open report, admin sees the report with the message text, Hide closes it and the message disappears for both people, Hidden filter lists it, Delete and Dismiss work, a candidate gets 403 on /admin/moderation, 390px no overflow.
- Full suite: 755 passed, 5087 assertions.
- Not done: company pages walk; realistic seed names.

## MSG2 - thread order
- Defect: threads read newest first, and a long thread kept the OLDEST 200 messages. Cause: the relation already orders by id ascending, so the extra `latest('id')` was ignored. Now `reorder()` first: the newest 200, shown oldest to newest.
- The newest message scrolls into view on open and after sending.
- Test: 3 messages in order, then 205 more: newest shown, oldest dropped, order kept.
- Full suite: 756 passed, 5091 assertions (first run had one failure in Phase4MatchingTest via HotQueryBudgetTest, score 33 vs <30; it passed alone and on the rerun; not diagnosed).

## FLAKE1 - matching test was not hermetic
- Cause: `makeUser()` fills the candidate profile with faker values (headline, country, years, remote preference). A random "Marketing ..." headline scored the bad-match job 33 instead of under 30 (reproduced: Marketing Manager in Cairo scores 33).
- Fix: `candidateWithCv()` pins those profile fields (callers can override). No product change; scoring is the same.
- Full suite: 756 passed, 5091 assertions.

## C1 - company page told an employer a false reason
- A company created by its employer, with no description, said it was in the directory "because it has jobs or a public registry record". Now it says "No description yet. This company was added by its employer on this site." Imported companies keep the old sentence.
- Arabic string added to design/arabic-unreviewed.md. Test covers both.
- Full suite: 757 passed, 5095 assertions.

## SEED1 - realistic names in the e2e seed
- Names only. Companies: Marsa Payments, Delta Maritime, Brightwell Software, Harbor Studio, Najd Analytics, Lantern Support, Fjordline Shipping ASA, Capitol Data Corp, Oasis Holding Group, Falcon Cloud Systems. People: Nadia Khalil (admin), Karim Adel, Salma Farouk (Omar Hassan unchanged). Seeded people no longer come from faker names.
- e2e/*.mjs specs updated to the new names (not re-run in this pass; only the seed and the PHP suite were).
- Postings, titles, salaries and company facts untouched. Names invented, none is a real company that I checked; they are placeholders for demo screens.
- Full suite: 757 passed, 5095 assertions.

## Phase DEPLOY (deploy readiness, preparation only)

Done and run for real on a scratch copy in production mode (APP_ENV=production, APP_DEBUG=false, `composer install --no-dev`, config/route/view/event caches, fresh scratch database, migrate, seeder, scheduler list, `queue:work --stop-when-empty`, security headers, plain 404, dump and restore): the app boots and serves. Nothing was deployed anywhere.
- DEPLOY1 `TRUSTED_PROXIES` (read through config, so it survives `config:cache`). Behind HTTPS termination the app used to see http. Two tests.
- DEPLOY2 `.env.production.example`, standalone error pages (404, 403, 419, 429, 500, 503) with Arabic strings (also in design/arabic-unreviewed.md), test.
- DEPLOY3 `DEPLOY.md` rewritten as the single day-of file (first install, `.env`, web server, worker for VPS and for shared hosting, scheduler, storage paths, permissions, security, backup and restore, update steps, smoke test). The old upgrade notes and migration table moved to `docs/UPGRADE-AND-MIGRATIONS.md`.
- Found: `public/build` is not in git, so the front end must be built on the server. A project copied from a dev machine with a stale `bootstrap/cache` crashes under `--no-dev`: delete `bootstrap/cache/*.php` first.
- Not verified (listed in DEPLOY.md section 10): real HTTPS host and proxy, real SMTP, systemd or supervisor and shared-host cron on a real server, pdftotext and ffprobe on the server, upload size limits in nginx and PHP, backup and restore on the real host.
- Not done: no stricter upload rate limit than Livewire's default 60 per minute.

## FREE1 - installing on a host with no command line

- One-time HTTP installer at `/_setup/<token>`: `routes/setup.php` and `app/Http/Controllers/SetupController.php`. It runs once (lock file in `storage/framework/setup.lock`), compares the token in constant time (24 characters minimum), creates `APP_KEY` into `.env` if missing, then `migrate --force`, `db:seed --force`, `storage:link`, `config:cache`, `view:cache`, `event:cache`. It stops at the first failed step and says which. It sits outside the web middleware group on purpose (no `APP_KEY` yet means no sessions) and it has no throttle: the rate limiter needs the `cache` table, which does not exist before `migrate`. The token is the lock.
- Root `.htaccess` for hosts whose web root cannot be `public/` (InfinityFree and similar): routes everything to `public/index.php` and lets `/storage/...` through instead of blocking it. `PUBLIC_UPLOADS_PATH` covers hosts that forbid symlinks, so uploads go to `public/uploads` and are served directly.
- `FREE-HOST.md`: the short path for a shared host (what the host must have, upload, `.env`, setup over HTTP, removing the installer, cron, storage without symlinks, limits).
- Verified end to end on the built zip (`/downloads/globaljobhunter-upload.zip`, 12,842,175 bytes): unzip, `.env`, GET and POST the setup route, migrate and seed, the site served. Not verified: a real InfinityFree account, a real host's PHP upload limits, and the root `.htaccess` (there is no Apache in this sandbox).
- Full suite: 779 passed (5212 assertions).

## MARIADB - the app runs on MariaDB as well as MySQL 8

InfinityFree (and most free hosts) give MariaDB, not MySQL. The target is now "works on both", without lowering anything.

- Audit of MySQL-8-only dependencies: collation was already config-driven (`DB_COLLATION`, default `utf8mb4_unicode_ci`); no `utf8mb4_0900_*` anywhere; no generated columns and no CHECK constraints in the migrations; one FULLTEXT index (`jobs_title_description_fulltext`, used by `JobSearch` with `MATCH ... AGAINST`); `->json()` columns, `JSON_EXTRACT`/`JSON_UNQUOTE`, window functions, CTEs, `upsert`, `insertOrIgnore` and `lockForUpdate` all have MariaDB equivalents. The docs' claim that the schema uses generated columns was wrong and is corrected in DEPLOY.md, FREE-HOST.md, INSTALL.md, README.md, `.env.example` and `.env.production.example`.
- Real MariaDB 10.6.20 installed in the sandbox (user-space tarball, port 3307, separate data dir). First full run: 764 failed, all `SQLSTATE 1067 Invalid default value for 'first_discovered_at'` - MariaDB ships `explicit_defaults_for_timestamp=OFF`. Fixed in `config/database.php`: every mysql and mariadb connection sends `SET SESSION explicit_defaults_for_timestamp=1` (`DB_TIMESTAMP_COMPAT`, on by default, with a comment saying how to turn it off). The schema is unchanged.
- `MarketStats` top-N queries ordered by count only, so equal counts came back in a different order on the two engines (the market overview test caught it). They now break ties by name. Same list on both engines.
- `tests/bootstrap.php` accepts `mariadb` as well as `mysql` for `DB_CONNECTION`; the rest of its guard (database `jobhunter_test`, user `jh_test`, local host) is unchanged.
- `tests/Feature/DatabaseEngineCompatTest.php`: asserts the session variable really is 1 on the live connection and that the FULLTEXT index is still there, so a silent drop of either becomes a failing test.
- Results, full suite alone, one number each: MariaDB 10.6.20 **781 passed (5216 assertions)** (with `DB_CONNECTION=mariadb`), MariaDB 11.8.10 **784 passed (5236 assertions)**, MySQL 8.0.40 **784 passed (5236 assertions)**. The 11.8.10 run is the target host version; the last three runs are on the same tree as the upload zip. Production boot on MariaDB through the HTTP installer: fresh database, `migrate` and `db:seed` done, config/view/event caches done, `/` 200, `/login` 200, `/up` 200, `/jobs` 302 to login, and a real `MATCH ... AGAINST` search returning the expected row, plus `JSON_EXTRACT`, a window function and a CTE on the same database.
- Engine differences that remain: none found in the suite. MariaDB older than 10.6 was not tested and is not claimed.

## DATA1 - deploying the site with its data, and with no usable test password

The site goes up with the real jobs, companies, sources and taxonomies, loaded into MariaDB 11.8.10, not with an empty database.

- Dump: data only, no `CREATE TABLE`, so no `utf8mb4_0900_ai_ci` travels to a MariaDB that would reject it (`--no-create-info --complete-insert --no-tablespaces --single-transaction`, runtime tables excluded). Size 30,173,991 bytes. Non-empty tables: jobs 3,984; companies 265; source_job_records 4,075; duplicate_detection_logs 4,075; company_career_pages 38; source_scan_logs 28; languages 16; sources 11; permissions 8; company_source_links 4; roles 3; plans 3; source_health_metrics 3; company_enrichment_reviews 2; scheduled_task_runs 2; market_snapshots 1; users 0.
- `scripts/split-data-dump.py` cuts it into files under a size limit (default 8 MB) at statement boundaries only, refuses a dump whose lines do not end in `;`, packs by table so a table only spans files when it is bigger than the limit alone, and writes `MANIFEST.txt` with the import order. On this dump: 4 files, largest 7.95 MB. Imported all four into a real MariaDB 11.8.10 database in order: every table's row count matched the source.
- `php artisan data:import` and the same service behind a step in the HTTP installer: foreign keys off, empty every table except `migrations`, load, then replace every imported password with a random one and re-create the super admin from `SUPER_ADMIN_*` with that password. `db:seed` runs after it so the catalogue is repaired even if the dump is older than the code.
- Why empty-then-load: migrations insert their own catalogue rows and the dump carries ids from the source machine. With `INSERT IGNORE` the import silently dropped `remotive` and `remoteok` - no error, two sources gone. Emptying first gives an exact match.
- Passwords: the dev database has 0 users, so this dump carries no login-able account at all. The random rewrite exists anyway so a dump that does contain users cannot ship a known password. Verified by test: an imported user with a known password cannot authenticate afterwards, and the super admin from the environment can.
- Render check on MariaDB 11.8.10 with the imported rows: `/jobs` 200 and on screen "3,984 Active jobs / 265 Companies / 1 Users", `/companies` 200 with "265 companies", a company page 200 ("Fluence International, Inc."), `/admin` 200, `/` 200.
- Not done: the dump is not imported through the HTTP installer on a real host yet (the service and the step are tested here), and a real phpMyAdmin import of the four parts was not run on InfinityFree.
- Full suite: 784 passed, 5236 assertions (MySQL 8.0.40 and MariaDB 11.8.10).

### DATA1 correction - the dump now imports with foreign key checks ON

The first set failed on the host: `company_career_pages` was in an earlier file than `sources`, so its foreign key had no parent row, and every file started with a `/* */` block comment the host importer refuses.

- The dump is now produced table by table in dependency order (`sources`, `companies`, `company_career_pages`, `jobs`, then the tables that reference jobs, then the catalogue) and carries no users.
- The splitter starts each file with a `--` comment line, keeps `SET NAMES utf8mb4;` only, and gained `--reset-file`: a few `DELETE FROM` statements at the top of part 1 for the catalogue tables a migration seeds (`role_has_permissions`, `permissions`, `roles`, `plans`, `languages`, `sources`). Without them the import collides on ids the migrations already used.
- Verified on a fresh MariaDB 11.8.10 database with foreign key checks **on** (never disabled): migrate, then the four parts in order. Counts: jobs 3,984; companies 265; sources 11; company_career_pages 38; source_job_records 4,075; duplicate_detection_logs 4,075; languages 16; roles 3; permissions 8; plans 3; users 0. Then `/jobs` rendered 200 with "3,984 Active jobs / 265 Companies" and a company page 200.
- Trap found and documented: importing after the seeder has run replaces the roles table, so the admin loses the `super_admin` role (still able to sign in, no longer an administrator). Fix: delete `storage/framework/setup.lock` and press setup again - it finds no data files, leaves the data alone, and the seeder restores roles. The CLI and setup paths run import before seed, so they are unaffected.
- `data:import` re-run over the same four files: 17 tables, counts unchanged, super admin created from the environment.



## MOBILE1 - the phone layout was broken because the media queries were dead code

The live site looked broken on the user's phone at about 412px: the nav wrapped across the header, the Create account button was cut off at the right edge and the hero heading stayed desktop-sized.

- Cause: `public/css/app.css` had one stray `}` at the end of the landing block. It closed a level that was never opened, so everything after it was swallowed by the parser, including both phone media queries (900px and 600px). The phone rules had been written and never ran. Nothing was wrong with the rules themselves. The file's brace depth now ends at 0, and that is checked before any CSS commit.
- Header: with the media queries live, the three section links collapse into a `<details>`/`<summary>` menu button, so the row is logo, menu, EN/ع, Sign in at every phone width. No script. The panel opens inside the viewport (measured at 390: x 6 to 206). Same links, same labels, same destinations.
- Hero: the art column and its floating card are hidden below 900px, which is what the sheet always intended, and the heading steps to 1.5rem below 600px, so it is three lines instead of four. Subcopy and search card follow at mobile spacing.
- Tap targets: buttons, sidebar links, filter rows, footer links and the collapsed section links are at least 44px tall on phones.
- Measured, 390px, Arabic: `document.documentElement.scrollWidth` was 500 against a 390 viewport before the fix and is 390 after it.
- `e2e/mobile-probe.e2e.mjs` (committed) drives the real site at 360, 390, 412 and 414px, English and Arabic, signed out and signed in, over `/`, `/jobs`, `/companies`, `/companies/1`, `/dashboard`, `/admin` and `/profile`, and fails if `scrollWidth` exceeds the viewport or any element crosses the edge. Every combination passes with scrollWidth equal to the viewport and no element past the edge, in ltr and rtl.
- Layout only: no copy, content or data changed.
- Not done: inline text links inside job cards ("View original posting") stay inline at 41px tall; filter checkboxes are 22px inside 44px labels; dialogs were not exercised at these widths; nothing was tested on the user's phone or on the live host, only Chrome at the widths above.
- Full suite on this tree: 784 passed, 5236 assertions (MySQL 8.0.40).

## CACHE1 - static files carry a version, so a replaced stylesheet is not served from cache

The live host serves `/css/app.css` with `Cache-Control: max-age=2592000` (30 days) and the pages linked it with no version string, so the user's phone kept the old stylesheet after the fix and still rendered the broken layout until a forced revalidation.

- `App\Support\Assets::url($path)` appends `?v=` and the file's own `filemtime()`. All five static links use it: the four stylesheets in `partials/styles.blade.php` (fonts, graphite-tokens, graphite-system-theme, app) and `js/stack-tables.js` in `layouts/app.blade.php`. Those were the only css and js links in the app.
- Why the modification time and not a commit id: the host has no git and is deployed through a file manager, so a commit id would have to be typed by hand on every push. `filemtime()` changes by itself when the file is replaced, so the version is always right with no deploy step. An env override is not needed yet; if a fixed string is ever wanted, it goes in `config/app.php`.
- `tests/Feature/AssetVersionTest.php`: every landing stylesheet carries `?v=<mtime>`, the app layout's script carries it, no link to the app's own `/css` or `/js` is left unversioned on `/`, `/jobs`, `/companies` and `/dashboard`, and the version changes when the file changes.
- Verified in a real browser at 390px against the built site: all four stylesheets requested with their version and answered 200 (`/css/app.css?v=1796435733`), `scrollWidth` 390, the phone media query live (section links `display:none` behind the menu button, hero heading 24px).
- Still cached by the browser on the first load after the push: the HTML already held is the old HTML with the old link, so the CSS is fetched fresh only once the new page is loaded. No host cache clear is needed.
- Full suite, corrected: the first run of this tree reported 800 tests but one of its batches had started before the commit landed, so `GraphiteTokensTest` was never run against the versioned links and failed when it was. It is fixed in `6b1612e`. Clean run after the fix, three batches (242 + 302 + 271) because one single-process run takes about 130 seconds and the shell here is cut at 120: **815 tests, 5429 assertions, zero failures**.

## SNAP1 - the pages say the data is a fixed import

The host has no scheduler, so nothing there refreshes a listing or marks one expired. The landing page still showed "3,984 LIVE JOBS" and a paragraph about postings being marked expired instead of deleted, which on that host was not true. The copy stays; a notice carries the qualification.

- `partials/snapshot-notice.blade.php`: one paragraph in the site's warning style, included under the stats on the landing page and above the stat cards on the jobs page.
- English: "Fixed snapshot: this deployment was imported on 5 December 2026. Listings are not refreshed automatically here, so availability and expiry may be out of date. Check the original posting before you apply." Arabic is in `lang/ar.json` and in `design/arabic-unreviewed.md`.
- The date is written in the partial, not in config or `.env`: the host runs a cached config, so a new config key would be invisible there until `config:cache` ran again, and the notice would print the wrong date or vanish. Changing the import date later is one line at the top of the partial.
- `tests/Feature/SnapshotNoticeTest.php`: the landing page carries the notice with the English date, the jobs list carries it once signed in, and the Arabic page carries the Arabic text with "5 ديسمبر 2026".
- Verified in a real browser at 390px, English and Arabic, on `/` and `/jobs`: `scrollWidth` 390 against a 390 viewport on all four, the notice 358 to 360 wide starting at x 15/16, inside the screen in both directions. Screenshots sent with the report.
- Not done: nothing verified on the user's phone; the notice has no dismiss control.

## SEO1 / PUBHEAD1 - the public job page made honest and usable, and a real robots.txt

A stranger who lands on `/listing/{job}` is the one visitor this site has that is not already a user, and that page was the weakest one.

- Snapshot notice on the public listing page, same partial as the landing page and the jobs list, both languages (Arabic in `lang/ar.json` and `design/arabic-unreviewed.md`).
- Slim header above the card: logo linking home, the language switch, Sign in, Create account. At phone widths the brand name drops so it stays one row; every target is 44px. Before this the page had no way back into the site at all.
- Entities decoded once. The stored description is HTML from the source, so a real ampersand arrives as `&amp;`; the view stripped tags and escaped, which printed `&amp;amp;` to the reader. It now decodes after stripping and before escaping. The signed-in job page was already correct because it parses the HTML through `HtmlSanitizer`; a test now pins both pages. The import path was not changed: storing the source's HTML as given is right, and one adapter that decodes on the way in (Greenhouse) is decoding HTML-escaped HTML, which is also right.
- Description direction: `dir="auto"` and `text-align:start` on the block, so English text inside the Arabic page reads left to right and aligns left, and an Arabic description still aligns right.
- `robots.txt` was a static file with `Sitemap: https://example.invalid/sitemap.xml` in production. It is now a route (`/robots.txt`), so the sitemap line is the site's own absolute URL from `url('/sitemap.xml')`; the static file is deleted, because a leftover copy would shadow the route. It allows `/` and `/listing/`, and disallows the signed-in paths.
- Tests: `tests/Feature/RobotsAndListingNoticeTest.php` (notice on the listing page in both languages, no double-escaped entity on either page, the header links, no static robots file left behind, the served robots text) and the older `SeoTest` robots test rewritten to the real sitemap URL.
- Verified at 390px in a real browser, English and Arabic: one-row header, `scrollWidth` 390 against a 390 viewport, the ampersand correct, the notice in place. `/robots.txt` served with `Sitemap: <site>/sitemap.xml`.
- Not done: `/sitemap.xml` still lists only the landing page, login and register, not the public listing pages. The 115 public listings are the crawlable job content, so this is the next SEO step if it matters.
- Full suite: 823 tests, 5470 assertions, zero failures (three batches, 242 + 302 + 279, because one single-process run takes about 130 seconds and the shell is cut at 120).

- Follow-up (PUBHEAD2, `c817a47`): on phones the header is one row again, logo, language switch and a single Sign in button, with Create account a plain text link that hides below 520px; checked at 360 and 390, English and Arabic, 66px tall, every control at least 44px, `scrollWidth` equal to the viewport in all four. `/sitemap.xml` now lists the qualifying public listings after the three fixed pages, using the same rule as the page, capped at 5,000 URLs: 118 URLs in 6,825 bytes on the imported data, and a job drops out as soon as a source stops allowing public display.
- Upgrade note: an existing install that already has `public/robots.txt` must delete it, because the route replaces it and a leftover static file would answer first.

## OAUTH1 - sign in with Google, LinkedIn and GitHub

- Real OAuth through `laravel/socialite` 5.33, added to `composer.json`. It brings four new packages with it: `firebase/php-jwt`, `league/oauth1-client`, `phpseclib/phpseclib` and `symfony/polyfill-php82`. `config/oauth.php` maps the three route keys to their Socialite driver and narrow scopes; `config/services.php` reads every credential from the environment.
- Nothing is hardcoded and nothing is enabled by default. A provider with no client id and secret is not offered at all: no button, and its route answers by sending the browser to `/login` with one sentence.
- Routes: `GET /auth/{provider}/redirect` and `GET /auth/{provider}/callback`, guest-only, throttled 30 a minute. The callback path is fixed because it is the string registered on each console: `APP_URL` plus `/auth/<provider>/callback`.
- `oauth_accounts` is one additive table, nothing on `users` changes. Unique on `(provider, provider_user_id)`, so one provider identity cannot be attached to two accounts, and unique on `(user_id, provider)`, so one person holds one row per provider.
- Linking rule, in order: an identity that signed in before decides the account, whatever address it sends now; otherwise an address the provider vouches for is matched to an existing account and attached to it; otherwise a new account is created. An address the provider will not vouch for never touches an existing account.
- What "vouched for" means, exactly: Google sends `email_verified`, LinkedIn sends it when it has one, and GitHub sends no claim because Socialite only reads a primary address that is already verified. An explicit `false` is refused. A missing claim is accepted and the claim is written on the audit line, so the difference stays visible instead of being guessed away.
- A brand-new person gets a verified candidate account: `email_verified_at` set (the provider proved the address), the candidate role, a profile and a candidate profile, and a random 40-character password, because `users.password` is NOT NULL. Nothing can be typed against that password.
- Suspended accounts are refused with the reason, as the password form does. An account with two-factor or an email code switched on goes to the same challenge the password form uses: the provider's answer does not skip a second factor.
- No path answers 500: a cancel at the provider, a state mismatch, a provider outage, a wrong secret or missing credentials all end on the sign-in page with one sentence. Provider failures are logged without the code or the token.
- Access tokens are never stored. Only the provider id, name, address and avatar are kept.
- Buttons on the sign-in and registration pages, shared partial, brand marks in `app/Support/SocialIcons.php`, styles in `public/css/app.css`. Nine new Arabic strings in `lang/ar.json` and `design/arabic-unreviewed.md`.
- Tests: `tests/Feature/SocialLoginTest.php`, 21 tests. The real round trip cannot run in the suite, so the provider's answer is faked at the Socialite driver and everything after it is real code against the real database: the redirect URL each driver builds and the scopes it asks for, linking, case-insensitive matching, new-account creation, refusal of an unverified or missing address, a linked identity staying on its own account, a second provider on the same account, suspension, the second factor, cancel, state mismatch, provider failure, the audit line, and the password form still signing in.
- Full suite: 846 tests, 5,597 assertions, zero failures (three batches, 242 + 312 + 292, because one single-process run takes about two minutes and the shell is cut at 120 seconds).
- Not done, and honestly open:
  - LinkedIn needs a LinkedIn Page and a public privacy policy URL before an app can even be created, and the site has no public privacy page today. That is a decision and some approved copy, not code, so it is not built.
  - No live round trip has been run: there are no client ids or secrets yet. Everything up to and including the redirect is verified in a real browser; the handshake back from a provider is not.
  - The screenshots of the buttons were taken with placeholder credentials in the environment, because that is the only way the buttons render before the consoles are set up.
- Upgrade notes for a host that already runs this site: the new `vendor` packages and the regenerated Composer autoload maps have to be uploaded (the host has no shell to run `composer dump-autoload`); `oauth_accounts` has to be created in phpMyAdmin together with its `migrations` row, since the one-shot setup route has already run; `bootstrap/cache/config.php` must be deleted after editing `.env`, or the new values are ignored; and the compiled views must be cleared because the sign-in and registration pages changed.
