# Security audit (Phase H, 2026-12-02)

Every claim below is backed by a named automated test that runs on the real MySQL database (jobhunter_test), or marked as a manual review finding. Nothing here is inferred from the presence of code alone.

## 1. RBAC and authorization
- Role model: candidate / admin / super_admin via spatie/laravel-permission. Staff middleware on every /admin route plus a second in-component guard in each admin Livewire component (route middleware does not run inside Livewire::test, so the component guard is the load-bearing one).
- Test: `PhaseHSecurityTest > RBAC matrix: guests ... and candidates get 403 on every admin page` walks all 16 admin pages; `RBAC matrix: staff reach the admin pages` confirms staff access.
- Policies: CandidateProfilePolicy, UserPolicy. Candidate-facing Livewire components scope queries by auth()->id(); ownership checks use findOrFail scoped to the user (CvReview) or explicit 404 (CV download).

## 2. Rate limiting
- Limiters registered in AppServiceProvider: login (5/min per email+ip), register (10/h per ip), search (60/min), ai (10/min), applications (30/min), CV download (60/min via route throttle).
- Tests: `login is rate limited after 5 attempts` (real RateLimiter state asserted), `rate limiters are registered for the sensitive surfaces`.
- Outbound: source adapters honor 429/Retry-After (Phase 2 tests: `honours HTTP 429 with Retry-After`).

## 3. XSS / CSRF / SQL injection
- XSS: job descriptions pass through HtmlSanitizer (allow-list: p/br/ul/ol/li/strong/b/em/i/h2-h4/blockquote; all attributes stripped). Test: `job descriptions are sanitized...` including script, onerror, onclick, iframe probes. Blade escapes everything else by default. E2E phase3 proves a hostile fixture description does not execute in a real browser.
- CSRF: Illuminate\Foundation\Http\Middleware\PreventRequestForgery is in the web middleware group (test: `CSRF middleware is enforced on the web group`). Laravel's VerifyCsrfToken self-disables inside PHPUnit, so enforcement is asserted structurally, not behaviorally; Livewire requires the token on every update request.
- SQL injection: Eloquent/Query Builder parameter binding throughout; raw selects are static strings (`select 1`). Test: `the search parameter is bound, not concatenated` sends injection probes and asserts a normal 200 and an intact jobs table.

## 4. CV storage
- CVs live on the `local` disk (storage/app/private), never under public/. Stored under random names, never the user's file name. Model hides extracted_text and storage_path from serialization. Download route: owner-only, 404 (not 403) for everyone else, X-Content-Type-Options: nosniff, throttled, and the file is deleted from disk when the record is deleted.
- Test: `a candidate cannot read or download another candidate's CV` (b gets 404 on both download and review; owner gets 200).

## 5. User data isolation
- Tests: applications page shows only own rows; notifications are only readable by their owner; CV isolation above. Existing phase tests cover job saved/favorite/applied states and job user states.

## 6. Two-factor auth and credentials
- 2FA (TOTP) with recovery codes exists and is tested (AuthenticationTest: challenge on login when 2FA is confirmed; secret is encrypted at rest, verified by a raw-column read).
- API keys entered on /admin/credentials are stored encrypted (Crypt) and never rendered back; ai_usage_logs store counts and timings only, never prompts, CV text or keys (schema comment + Phase B tests).

## 7. Queue failure recovery
- Test: `a failing queued job lands in failed_jobs and retry re-queues it` runs a real queue:work pass on the real database queue: the job fails, lands in failed_jobs with its exception, queue:retry re-queues it. Admin retry/forget UI is audit-logged (Phase G tests).

## 8. Error logging
- Test: `exceptions are written to the log channel with their message` writes through a real single-file channel and reads the file back. Production channel: stack (daily files under storage/logs). No external error tracker is configured (needs user's choice; not paid for).

## 9. Backup and restore (verified for real, 2026-12-02)
- scripts/backup.sh: mysqldump --single-transaction --routines --triggers of jobhunter into backups/ (gitignored), gzipped.
- Real verification: backup jobhunter-20261202-065437.sql.gz (3.7 MB) was restored into a separate scratch database (jobhunter_restore_check). Row counts matched exactly on jobs (3,689), companies (118), users, applications, scheduled_task_runs, migrations (26). A content check (MD5 over the first 200 job titles) matched. The scratch database was dropped after verification.
- Not yet done: a scheduled/off-site backup (needs cron + a destination; listed under Blocked in the readiness report).

## 10. Index audit
- Test: `hot query columns are indexed` checks information_schema.statistics for the hot columns: jobs(status, published_at, company_id), source_job_records(job_id, source_id), applications(user_id), job_user_states(user_id), cvs(user_id), ai_usage_logs(created_at), audit_logs(created_at), notifications(notifiable_id).
- Finding during the audit: jobs has no source_id column at all (the jobs-to-source relation lives in source_job_records, which is indexed on both FKs). An initial draft of the audit assumed the column; the test caught the wrong assumption, and the audit list now reflects the real schema.

## Manual review notes (no test can prove these)
- Session driver: database; session lifetime default. Cookies are httpOnly+sameSite by framework default.
- SecurityHeaders middleware sets a conservative CSP and frame denial on every web response (App\Http\Middleware\SecurityHeaders; present in the web group, listed in the CSRF test's group dump).
- Mass assignment: every model uses explicit $fillable or $guarded=[] with server-side validation on inputs.
