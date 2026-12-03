# Master roadmap

Status values are only what has been verified. "Built" means the code and tests exist; "verified live" means a real external call succeeded and its result was stored.

| Phase | Area | Status |
|---|---|---|
| A | Job Intelligence | Closed, commit 4276432 (approved). |
| B | AI Career | Built, awaiting live provider verification. See STATUS.md. |
| C | Applications (kanban) | Built and tested. See STATUS.md. |
| D | Companies directory + independent discovery (Wikidata, GLEIF; OpenCorporates report only) | Closed: directory, enrichment with shared-name review guard, and independent discovery verified with real fetches (5 no-job EG companies imported with provenance). OpenCorporates report ready, decision open. |
| E | Notifications (log mailer; SMTP waits for account details) | Built and tested. Email delivery awaits SMTP details. |
| F | Market intelligence | Built and tested. See STATUS.md. |
| G | Admin intelligence (health, queue, scheduler, failed jobs, source health, AI provider health, usage) | Built and tested; scheduler recorder verified with a real schedule:run on jobhunter. Cron entry still needed on the server. See STATUS.md. |
| H | Security and reliability audit, backup/restore | Closed as audited and tested: docs/SECURITY_AUDIT.md + docs/PRODUCTION_READINESS.md; backup+restore verified for real on a scratch DB. Cron/supervisor/off-site backup still need the server. |
| I | Monetisation: plans, subscriptions, internal invoicing, credits/limits enforcement | DONE (commit below; prices NULL, no real payments) |
| J | Global Companies Directory | DONE (SEC EDGAR live-verified; Companies House blocked on his key) |

## Standing rules
- Additive migrations only. No jobs deleted. All sources disabled by default.
- No mock counts as proof of a real integration. Real MySQL tests. STATUS.md updated and one commit per phase.
- No paid or destructive action without the user's approval. No real payments before approval.

## Needs the user's action
- AI provider keys (/admin/credentials) and provider choice (/admin/settings); then run the check button or `php artisan ai:check --provider=<name>`.
- AI prices per million tokens (from each provider's own price page) if cost estimates are wanted.
- SMTP account details (Phase E).
- Review config/fx.php rates, or choose a rate provider.
- Review the 14 global Greenhouse/Lever boards.
- USAJOBS and Jooble keys.
- OpenCorporates: officially deferred by the user (2026-12-02, Telegram 47579301); no subscription, no paid calls.
- Cron entry on the server (`* * * * * php artisan schedule:run`) so the registered schedule actually fires (Phase G).
- Plan prices, payment provider and any live payment approval (Phase I).
| K | Global UX (Arabic RTL, dark mode, accessibility) | DONE 2026-12-03 |
| L | Saved-search job alerts (user-approved proposal 1) | DONE 2026-12-03 |
| M | Application follow-up reminders (user-approved proposal 2) | DONE 2026-12-03 |
| N | Company watchlists (user-approved proposal 3) | DONE 2026-12-03 |
| O | Read-only API (user-approved proposal 4) | DONE 2026-12-03 |
| P | More free registries (user-approved proposal 5; keyless sources only) | DONE 2026-12-03 |
| Q | Fresh-install data path (jobs:first-import, empty-catalogue state, INSTALL.md) | DONE 2026-12-03 |
