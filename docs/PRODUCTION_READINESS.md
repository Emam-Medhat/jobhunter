# Production readiness report (Phase H, 2026-12-02)

Status levels, per the user's instruction:
- **Implemented**: code exists.
- **Tested**: automated tests on the real MySQL database prove it (Pest 263 passed / E2E suite green at the Phase H commit).
- **Production Verified**: proven on the live jobhunter database or with a real external call whose result was stored.
- **Blocked**: needs the user's action; cannot be finished without it.

## Core platform
| Area | Status | Evidence |
|---|---|---|
| Job ingestion (Remotive, Remote OK, Greenhouse rows 1-24, Lever rows 1-24) | Production Verified | Phase 2: real fetches wrote 3,689 real jobs to jobhunter; 429/Retry-After honored |
| USAJOBS, Jooble | Blocked | Need API keys from the user |
| 14 global Greenhouse/Lever boards | Blocked | Awaiting the user's review of docs/COMPANY_LIST.md rows beyond 24 |
| Search, filters, job detail, saved states | Tested | Pest + Playwright phase3/phase4 |
| Job intelligence (Phase A) | Tested | Real MySQL tests; commit 4276432 approved |
| Companies directory + independent discovery | Production Verified | Real Wikidata/GLEIF fetches wrote rows; 5 no-job companies imported with provenance |
| Market intelligence (Phase F) | Production Verified | Snapshot #1 computed from real jobs; verified correct |
| Applications tracker (Phase C) | Tested | Nothing is ever sent to employers by design |
| Notifications (Phase E) | Implemented + Tested | Digest/follow-up logic tested; delivery Blocked on SMTP details |
| AI Career (Phase B) | Implemented + Tested with mock AI | Blocked for production: no provider keys; mock AI is not proof of a provider |
| AI cost/token analytics | Tested | ai_usage_logs real; costs "not priced" until the user enters prices |
| Admin intelligence (Phase G) | Tested + Production Verified (scheduler recorder) | Real schedule:run recorded 2 runs on jobhunter |

## Security and reliability (Phase H)
| Item | Status | Evidence |
|---|---|---|
| RBAC / authorization | Tested | 16-page matrix: guest denied, candidate 403, staff OK; in-component guards |
| Rate limiting | Tested | Real limiter hits asserted (login 5/min); limiter registry test |
| XSS | Tested | Sanitizer allow-list + browser E2E with a hostile description |
| CSRF | Tested (structural) | PreventRequestForgery in web group; PHPUnit self-disable makes behavioral assertion impossible |
| SQL injection | Tested | Injection probes on search; parameter binding throughout |
| CV storage security | Tested | Private disk, random names, owner-only 404 download, nosniff, delete-on-model-delete |
| User data isolation | Tested | CVs, applications, notifications, job states |
| 2FA | Tested | TOTP challenge, encrypted secret at rest, recovery codes |
| Database backup | Production Verified | scripts/backup.sh; real dump taken 2026-12-02 (3.7 MB gz) |
| Restore verification | Production Verified | Restored into a separate scratch DB; counts + content MD5 matched; scratch dropped |
| Scheduled/off-site backup | Blocked | Needs server cron and a backup destination from the user |
| Queue failure recovery | Tested | Real queue:work failure → failed_jobs → retry re-queues |
| Error logging | Tested | Real file-channel write/read; external tracker Blocked (user's choice) |
| Index audit | Tested | information_schema check on 10 hot columns; one wrong assumption (jobs.source_id) caught and corrected |
| Performance (baseline) | Implemented | 3,689 jobs; jobs page indexes present; no load test run — see below |

## Operations
| Item | Status | Evidence |
|---|---|---|
| Scheduler | Implemented | Registered in routes/console.php; runs recorded. Blocked for production: server cron entry missing |
| Queue workers | Implemented | queue:work required; no supervisor/systemd unit on this server (Blocked: server setup) |
| SMTP email | Blocked | Awaiting account details |
| AI provider keys | Blocked | /admin/credentials + ai:check |
| Payments (Phase I) | Not started; approval required before any real payment | Per standing rule |

## Honest gaps (not covered by any test)
- No load/stress test has been run; performance at 100k+ jobs is unproven.
- No third-party penetration test; the audit above is self-run.
- The E2E suite runs on fixture data in jobhunter_test, never on jobhunter.

## Known incidents during this phase
- Zombie mysqld processes from killed runs twice grabbed the dev socket; cleaned up; mysqld now runs detached via setsid. Dev-only, no data impact (verified counts after restart).

## Phase J update (Dec 3, first slice)
- Implemented + Tested: directory schema + provenance, importer dedup ladder, SEC EDGAR import (byCik + byTicker), directory UI with filters and honesty/coverage lines. Pest 288 green; E2E phasej green.
- Production Verified: SEC EDGAR import (one live fetch wrote Apple Inc. to the real DB; re-import attached without duplicates).
- Blocked: Companies House live verification (needs his free key registration); exact CH rate limit to re-verify from official docs before heavy use.

## Phase J close (Dec 3)
- Implemented + Tested: everything in the Dec 3 first-slice block plus admin registry import actions with authorization tests; full Pest 291 green; full E2E regression green incl. phasej.
- Production Verified: SEC EDGAR import (live fetch -> real DB write -> re-import attach, no duplicates).
- Blocked (his action): Companies House key (free registration with his email), then CH live verification; exact CH rate limit re-verification before heavy use.

## Phase K close (Dec 3)
- Implemented + Tested: per-user theme (light/dark/system) + locale (en/ar) with middleware, RTL layout, dark palette incl. themed controls, skip link / aria-current / focus-visible / reduced-motion, /settings/appearance page. Full Pest 300 green; full E2E regression green incl. phasek (95 PASS, 56 screens zero overflow).
- Production Verified: none needed - no external service involved (UI/UX only).
- Limit: Arabic covers chrome (nav, labels, appearance page), not full page body copy.

## Phase L close (Dec 3)
- Implemented + Tested: saved searches (save from /jobs, manage on /saved-searches, per-user cap, owner-only access) and daily/weekly alerts through the existing notification channels, with watermark dedupe. Full Pest 308 green; full E2E regression green incl. phasel.
- Production Verified: none - no external service involved. Alert DELIVERY depends on the server cron entry (still his action), same as all other schedules.

## Phase M close (Dec 3)
- Implemented + Tested: stage-based follow-up suggestions, snooze, stale-application nudges inside the daily FollowUpDue. Full Pest 314 green; full E2E regression green incl. phasem.
- Production Verified: none - no external service. Delivery depends on the server cron entry (his action), like all schedules.

## Phase N close (Dec 3)
- Implemented + Tested: company watch/unwatch, Watching directory tab, daily new-job alerts for watched companies with per-watch watermark dedupe. Full Pest 320 green; full E2E regression green incl. phasen.
- Production Verified: none - no external service. Delivery depends on the server cron entry (his action), like all schedules.

## Phase Q close (Dec 3)
- Implemented + Tested: `jobs:first-import` (keyless sources end to end), SourceSeeder + PlanSeeder in DatabaseSeeder, MySQL defaults in .env.example, staff/candidate empty-catalogue states on /jobs, first-run callout on /admin/sources, INSTALL.md, scripts/fresh-install-check.sh. Full Pest 341 green (1741 assertions).
- Production Verified: a real run on an empty throwaway database wrote 639 jobs from Remote OK, Remotive and eight approved boards with zero failures, and the same install rendered the empty state before it and the populated list after it.
- Still not verified: scheduled discovery (off by design until a source is enabled), the keyed sources, SMTP delivery, cron and queue worker (his action items).

## Phase C1 to A2 close (Dec 4)

What shipped in this stretch, each with its own STATUS.md entry: company pages with public-registry enrichment (C1), social notifications (N1), company posts (C2), employer messaging with a report path (MS1), an entitlements and RBAC audit (RB1), post media with a per-plan storage quota (M1), moderation of posts, comments and messages with an audit row (MOD1), the application pipeline in the user's stage names with interviews and a CV version per application (P1), interview reminders (P1b), Arabic and English with real RTL (I18N1), and the admin analytics page with its indexes, short cache, date range and per-source counts (A1, A2).

- Implemented + Tested: full Pest 505 green (2390 assertions); browser suites for the RTL shell (8 steps) and the analytics page green. Every phase added its own feature tests, authorization and isolation checks, and a browser pass where the change was visible.
- Production Verified: local MySQL only, with real seeded data in the browser runs. No external provider was contacted for any of these phases; messaging, media, moderation and analytics are all in-app.
- Language: every `__()` string in every Blade view has an Arabic entry (494 keys), Arabic dates are formatted without needing the intl extension, and the document flips to RTL with the sidebar on the right. Validation messages from Laravel, model attribute names and stored content stay as they are.
- Operations: the new `notifications:send --kind=interviews` schedule needs the same server cron entry as every other command here. Nothing runs on its own without it.
- Still not verified: SMTP delivery, the queue worker under load, a managed media service (media is on the local public disk), payments (no provider and no approved prices), SMS and OTP delivery by a real provider, off-site backup, and a real PHP 8.2 deploy.
- Honest gaps carried forward: interview reminders are in-app and email only, with a 24-hour window on an hourly schedule and no calendar export; the analytics cache is a plain 60-second key with no explicit invalidation; the Arabic strings are keyed by the English source text, so changing an English label drops its Arabic until the key is updated; the moderation queue does not notify the author of the action; and the language switcher only exists on signed-in screens.

