# Baseline audit (STEP 1), 2026-12-02, commit 9277e15

Method: read the repo (24 commits; 16 migrations; 21 models; about 45 service classes; 8 Livewire admin/candidate groups), STATUS.md, docs/, routes, scheduler, tests and the real `jobhunter` database (table sizes from information_schema are InnoDB estimates, not exact). Test run at this commit: Pest 175 passed (847 assertions) on MySQL jobhunter_test; Playwright jobs-page 7, admin 8, phase3 14, phase4 10, screens 44 page loads. Classes: IMPLEMENTED (code + tests + real data path seen), PARTIAL, MOCKED (only exercised with fakes), MISSING, UNVERIFIED (exists but never run against the real external system).

## Classification against the roadmap
| Area | Item | Class | Evidence / gap |
|---|---|---|---|
| A Job intelligence | Remote eligibility | PARTIAL | RemoteEligibility classifier + `jobs:audit-remote` (text reading, read-only). Not stored, not used by the filter. Real data: 5 explicit, 14 location-only, 5 mixed. Needs a DB column and approval |
| A | Job quality score | MISSING | no column, no code |
| A | Duplicate detection | IMPLEMENTED | fingerprint + JobIngestor merge, duplicate_detection_logs (~2.9k rows), admin Merges page with reversal |
| A | Expired job detection | PARTIAL | StaleJobExpirer (14 days unseen, only if all listing sources scanned OK afterwards), daily at 03:30. No live link check |
| A | Salary extraction/normalisation | PARTIAL | Normalizer::salary parses text and stores min/max/currency. No currency conversion, no period (hour/month/year) normalisation, no confidence |
| A | Freshness monitoring | PARTIAL | last_seen_at, published_at exist. No dashboard or metric |
| A | Source reliability | PARTIAL | consecutive_failures, retry_after_until, daily source_health_metrics (0 rows in the real DB because no source is enabled). No reliability score |
| A | Import observability | PARTIAL | source_scan_logs (25 rows), admin Sources page, per-source status. No run history page, no alerts |
| B AI | Explainable matching | IMPLEMENTED | MatchEngine: 0-100, weights from /admin/settings, per-criterion components, skills, strengths, weaknesses, explanation; 12 tests; 3,700 jobs in 0.34 s |
| B | AI rerank | MISSING | not built |
| B | Skills gap analysis | PARTIAL | missing skills per match + dashboard aggregate. No learning plan, no market link |
| B | CV tailoring | MOCKED | Optimizer with review/approve and guards, tested only with a fake provider |
| B | ATS compatibility | MOCKED | field in the analysis schema (ats_score, ats_issues), only produced by a fake provider in tests. No rules-based ATS check |
| B | Interview prep, application answers | MISSING | |
| B | Real provider integrations | UNVERIFIED | OpenAI/Anthropic/Gemini adapters exist, no key, never called. `php artisan ai:check` prepared |
| C Applications | Lifecycle, kanban, interviews, reminders, offers, analytics | MISSING | only job_user_states (saved, favorite, applied_at, note). No application table, no stages |
| D Companies | Company table / jobs link | PARTIAL | companies (108 rows: id, name, normalized_name, website only), company_career_pages (38), jobs.company_id |
| D | Wikidata, GLEIF, OpenCorporates | MISSING | research only (message of 2026-12-01). OpenCorporates needs his licence/cost decision |
| D | Profiles, career page monitoring, provenance, verification timestamps | MISSING | no provenance columns, no pages |
| E Notifications | email, digests, alerts, preferences | MISSING | no Mail/Notification classes, no templates, no preferences table. MAIL_MAILER is the log mailer: real SMTP never tested |
| F Market | salary insights, skills demand, trends, regional comparison, progress analytics | MISSING | data exists to build on (3k jobs) but no aggregation, and much of it is thin or unlabelled |
| G Admin | Source health | PARTIAL | Sources page with status, failures, retry-after and limits. No history charts, no alerts |
| G | AI provider health | PARTIAL | settings page + ai:check only; no usage/error dashboard |
| G | Job quality analytics, failed jobs/retry UI, performance monitoring | MISSING | failed_jobs table exists (0 rows) but no UI; no queue depth view |
| H Security | Ownership/authorization | IMPLEMENTED | policies, 404 on foreign CVs, browser-level checks, AuthorizationTest |
| H | Rate limiting | PARTIAL | login/register/2FA/uploads/AI daily limit. STATUS.md says named limiters for search/ai/applications were not attached |
| H | Audit logs | IMPLEMENTED | audit_logs table + admin page; admin access to candidate data is not built (by design) |
| H | CV storage, deletion, export | IMPLEMENTED | private disk, owner-only, permanent delete, export; tests |
| H | Backup and restore verification | MISSING | none |
| H | Queue monitoring | MISSING | worker only run in E2E; no Supervisor config tested; scheduler entries exist (sources:dispatch every 30 s, jobs:expire) but all sources are disabled |
| H | 2FA recovery codes | MISSING | listed pending in STATUS.md |
| I Monetisation | plans, credits, limits, subscriptions, payments, billing | MISSING | only a per-day AI limit in settings. No payment code. Needs his decisions and approval |
| J UX | responsive | IMPLEMENTED | redesign + 44 page checks (emulated mobile Chrome) |
| J | Arabic RTL, dark mode | MISSING | no dir handling, no theme, no translation files |
| J | Accessibility | PARTIAL | labels, focus styles, aria on controls; no audit (axe) run |
| J | Real mobile browser testing | UNVERIFIED | emulation only |

## Source integrations (real fetch + DB write status)
Remotive and Remote OK: verified earlier with real fetches. Greenhouse and Lever: real boards fetched for the approved 24-company group (the 14 global boards remain unreviewed and disabled). USAJOBS and Jooble: adapters written, no keys, never run. Adzuna and EURES: approval needed, no adapter. All 8 sources are currently disabled (enabled=0).

## Technical debt and risks
1. STATUS.md heading still says "Phase 1" and "sections 25 to 29 not received"; it is an appended log, not a current status. Needs a rewrite into a current-state page.
2. docker-compose.yml exists but there is no Dockerfile in the repo. It is unverified and likely not runnable.
3. Tests and E2E share one MySQL test schema. A stray queue worker once coincided with a failing test (cause unproven). Needs a separate E2E schema and a worker guard.
4. The queue is the database queue with the database cache store; the cache table does not exist in the test schema (a worker needed CACHE_STORE=file).
5. `jobs.experience_level` is crude (1,591 rows tagged lead). `jobs.country` comes from location text only.
6. Gulf & Egypt Only filters on the stored country alone; it does not read remote eligibility.
7. Companies table is thin (4 columns) and has no provenance, so the directory needs a new schema, not just more rows.
8. No notification, billing or application tables exist, so C, E and I are new schema.
9. Sources of truth for AI vs verified data: AI output is labelled in the UI, but there is no general provenance field for jobs.
10. Scheduler entry `sources:dispatch` is registered. It does nothing while every source is disabled; do not enable sources without his review.

## Implementation plan (dependency order, acceptance criteria)
Order follows his list. Each phase: real MySQL migration (additive only), Pest tests, Playwright for the critical flow, STATUS.md with evidence. External accounts, costs and the production actions below need his approval first.

1. **Phase 5 / A: Job intelligence.** Needs: nothing external. Columns on jobs: remote_eligibility (+reason), quality_score, salary_period, salary_normalised_usd and confidence. Services: RemoteEligibility stored via a backfill job, QualityScorer, SalaryNormaliser (fixed, documented rate table, labelled as an estimate), freshness and source-reliability metrics, import run history page. Accepts when: backfill covers all existing jobs without deleting any; the Gulf filter option for ambiguous remote works as he decides; each score has tests with real rows; admin page shows per-source reliability.
2. **Phase 6 / B: AI career.** Needs his AI key (never in chat) for real verification. Rerank (top N only, validated), rules-based ATS check (works without AI), interview prep and answer assistance with provider adapters. Accepts when: `ai:check` returns OK with a real key; mock tests stay labelled; failures and rate limits are tested.
3. **Phase 7 / C: Applications.** Needs Phase 5 data only. Tables: applications, application_events, interviews, offers, reminders. Kanban board. Never auto-submits. Accepts when: lifecycle transitions, ownership tests, Playwright kanban move.
4. **Phase 8 / D: Companies.** Needs approval of OpenCorporates terms and cost; Wikidata (CC0) and GLEIF can start. Schema with provenance + verified_at per fact, chunked imports, dedup review, /companies pages.
5. **Phase 9 / E: Notifications.** Needs an SMTP account from him (credentials via the vault/admin form, not chat). Preferences, digests, alerts, queue + retry. Accepts only with a real send verified to a mailbox he controls.
6. **Phase 10 / F: Market intelligence.** Needs A and D data. Aggregations with stated sample sizes and no claims on thin data.
7. **Phase 11 / G, H: Admin monitoring, reliability.** Failed jobs UI with retry, queue depth, backup/restore script with an actual restore test into a scratch schema, attach the rate limiters, 2FA recovery codes. Can run alongside other phases.
8. **Phase 12 / I: Monetisation.** Needs his decisions: plans, prices, payment provider, and approval of any live payment test. Credits and limits can be built behind a feature flag first.
9. **Phase 13 / J: Global UX.** Arabic RTL (translation files, dir switching), dark mode (CSS variables are in place), accessibility audit, and a real-device browser test he or a device cloud performs.

## Decisions I need from him before the affected phase
- Gulf & Egypt Only + Remote: exclude the 5 mixed and 14 location-only jobs? (needs a DB column)
- OpenCorporates: share-alike or paid licence?
- AI provider and key; SMTP account; payment provider and plans.
- Whether "Instinct" is a new name for this platform (assumed yes).
