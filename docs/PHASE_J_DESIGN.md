# Phase J - Global Companies Directory: design (pre-code, awaiting his go)

Per Telegram 48325348 (Dec 2 11:42am): J = Global Companies Directory (UX moves to Phase K). He approved studying AND implementing Companies House + SEC EDGAR from official FREE sources only, after verifying terms and rate limits. OpenCorporates/Crunchbase stay deferred. GAFI research only. This document is the required pre-code deliverable: database design, import/update/dedup plan, coverage/cost/terms test plan. NO code has been written for Phase J.

## 1. Database design (additive only; no destructive migration; no existing data changed)

Existing (keep untouched): companies (name, normalized_name UNIQUE, website, country, city, industry, description, employee_count, founded_year, legal_name, entity_status, wikidata_qid, lei, discovery_source, discovered_at, enriched timestamps), jobs.company_id FK (nullOnDelete), company_career_pages, company_enrichment_reviews (pending/resolved/dismissed), source_job_records.

New migration 2026_12_03_XXXXXX_phaseJ_directory (all additions nullable or defaulted):

companies (new columns):
- careers_url VARCHAR(500) NULL - official careers page (requirement 5).
- ch_number VARCHAR(20) NULL, UNIQUE - Companies House registration number.
- sec_cik VARCHAR(12) NULL, UNIQUE - SEC EDGAR CIK.
- last_verified_at TIMESTAMP NULL - when any official source last confirmed the record (requirement 5).
- INDEX (country), INDEX (city), INDEX (industry), INDEX (employee_count) - directory filters (requirement 2). normalized_name UNIQUE already serves name search and dedup.

New table company_source_links (provenance; one row per external-source sighting - requirement 5 "data source"):
- id, company_id FK cascadeOnDelete, source_key VARCHAR(20) (wikidata|gleif|companies_house|sec_edgar|job_ingest), external_id VARCHAR(60) NULL, first_seen_at, last_seen_at, UNIQUE(company_id, source_key, external_id). INDEX(source_key).

No changes to jobs, sources, source_job_records: linking stays jobs.company_id -> companies.id (requirement 4, zero duplication: one companies row, everything else FK).

Rationale for per-source columns (ch_number, sec_cik) matching existing wikidata_qid/lei pattern: consistent with Phase D, queryable, unique-enforced; avoids a generic EAV table.

## 2. Import / update / dedup plan

Import (each adapter separate, all disabled by default, none touches sources.enabled - requirement 8):
- CompaniesHouseService: official REST API (api.company-information.service.gov.uk), key via his approval (free registration). Commands companies:import-ch --query/--number, on-demand only; NO scheduler entry. Maps: company_name -> name/legal_name, company_number -> ch_number, registered_office_address -> country/city, sic_codes -> industry (first SIC + text), company_status -> entity_status. Sets last_verified_at, writes company_source_links row.
- SecEdgarService: data.sec.gov/submissions/CIK##########.json + company_tickers.json for lookup, declared User-Agent (verified live today: HTTP 200 with UA, blocked without). Maps: name -> legal_name/name, cik -> sec_cik, addresses -> country/city, sicDescription -> industry, tickers/exchanges stored in description metadata only if needed. US public companies only - stated in UI.
- CompanyUpdate: on re-import, update fields only when the official value differs; last_verified_at always refreshed; every run writes a company_source_links.last_seen_at bump. Update is additive-safe: never deletes a company (standing rule).

Dedup (requirement 6, extend Phase D2 pattern):
1. Exact: normalized_name match -> attach identifiers/links to the existing company.
2. Strong identifier: ch_number / sec_cik / lei / wikidata_qid already on another company -> conflict goes to review queue, never auto-merged.
3. Fuzzy candidates (same website domain, or same normalized legal_name, or same name+city): create company_enrichment_reviews row with source 'companies_house'/'sec_edgar' and reason 'possible duplicate'; admin resolves in the existing review UI. Auto-merge only on exact identifier equality with identical normalized_name; everything uncertain queues.

Directory UI (requirements 1-3, 7):
- /companies public-ish candidate page: paginated table + filters country, city, industry (sector), size bucket (1-10/11-50/51-200/201-1000/1000+), name search, and an "actively hiring" toggle = EXISTS (jobs active & not expired with company_id) (requirement 3).
- Company page: profile, identifiers with source labels, website + careers_url, last_verified_at, its active jobs, and the honesty line: "This directory is compiled from the listed sources and is not complete." (requirement 7). Admin sees edit + merge-review actions.

## 3. Coverage / cost / terms-of-use test plan

Cost: GBP 0. Both sources free. No paid call will be made; tests assert no HTTP client is ever constructed for OpenCorporates/Crunchbase.

Terms verification (before the first real fetch of each source):
- Companies House: read official dev-hub terms at implementation time and store terms_url on the source_links/config. Rate limit: NOT re-confirmed today (docs page restructured); historically 600 requests/5 min/key - will be re-verified from official docs before any fetch, and the adapter will take a conservative min_request_gap_seconds=1 and honor 429/Retry-After. Status stays "pending_credentials" until a real key exists.
- SEC EDGAR: fair-access policy - declared User-Agent required, max 10 req/s (we use 1 req/2s gap, honor 429). Verified live today: data.sec.gov answers 200 with a declared UA, blocks anonymous datacenter requests. company_tickers.json + submissions JSON are the sanctioned bulk-friendly route.

Coverage honesty (requirement 7):
- Directory page always renders the compiled-from line + per-source company counts from company_source_links (real DB counts, never hardcoded).
- Pest test: the page contains the not-complete wording and the counts match DB queries.

Tests (all real MySQL, jobhunter_test, migrate:fresh in testing only):
- Schema: new columns/indexes/table exist; uniques enforced (duplicate ch_number rejected).
- Import: recorded REAL response samples (minimal JSON captured from one live call per source at implementation) drive unit normalization tests; one live verification run per source on the real dev DB marks it Working only after a real fetch wrote real rows (standing rule). No live calls in CI/pest - fixtures only.
- Dedup: exact-match attach; identifier-conflict queues review; fuzzy queues review; auto-merge only the defined case; re-import updates last_verified_at and bumps last_seen_at without duplicating rows (count assertions).
- Requirement 8 test: after CH + EDGAR imports, sources.enabled is unchanged for every job source and no source status changed.
- Requirement 3 test: seed company with active job, with expired job only, and with none; the hiring filter returns exactly the first.
- Filters: country/city/industry/size/name each return the seeded match only.
- Isolation: tests hit jobhunter_test only; assert DB::connection()->getDatabaseName().
- E2E: directory page filters, hiring toggle, company page shows source + last-verified + honesty line; mobile overflow check; admin review queue resolves a duplicate.

PRODUCTION_READINESS.md will gain a Phase J block: Implemented / Tested / Production Verified (none - no external verification until real keys/fetches) / Blocked (CH key registration needs his email; EDGAR needs only his go since no key is required).

## Decisions already made by him (no question pending)
Wikidata + GLEIF continue; CH + EDGAR approved for study+implement on free official routes after terms/rate-limit verification; OpenCorporates + Crunchbase deferred; GAFI research only.
