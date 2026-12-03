# Source Research & Integration Plan (Phase 2, research only)

Date: 2026-12-01. No integration code exists yet. Nothing here is "Working": no source has been fetched into the database. Facts below come from the official pages listed. Items I could not confirm are marked UNVERIFIED.

Status labels follow the spec: Working / Pending Credentials / Approval Required / Unavailable. Today no source is Working. "Ready after approval" means the endpoint answered a single anonymous GET during research and needs no credentials, so integration can start as soon as you approve it.

## Comparison

| Source | Access | Cost | Coverage | Licence / terms (key points) | Rate limit | Status today |
|---|---|---|---|---|---|---|
| USAJOBS | Official REST API, free API key (email + key in headers) | Free | US federal jobs only (public by default) | Government data feed intended for job boards and apps | Max 500 rows/page, 10,000 rows/query. No per-minute number found (UNVERIFIED) | Pending Credentials |
| Adzuna | Official REST API, app_id + app_key | Free tier is for evaluation and personal use. Commercial or revenue-generating use needs a written licence | Multi-country (gb, us, ca, au and others; full country list UNVERIFIED, Gulf coverage UNVERIFIED) | Permitted use: personal search, publishing listings, research. 14-day trial for organisations, then licence for any product or service | Shown in your account, varies | Pending Credentials, and Approval Required for a SaaS |
| Jooble | REST API, key by form, one key per country domain | Free plan | Per-country. A key from jooble.org gives US only. UK, DE etc. need their own regional key | Key request form. Full terms UNVERIFIED | 100 requests/day per key per country, resets 00:00 UTC | Pending Credentials |
| Remotive | Public JSON API, no key | Free (paid private API exists) | Remote jobs worldwide, tech-heavy | Must link back to the Remotive URL and name Remotive as source. Must NOT pass Remotive jobs to other third-party sites. Jobs are delayed 24 h. Using the jobs to collect signups is a breach | Max about 4 calls/day advised, over 2/min is blocked | Ready after approval (endpoint answered) |
| Remote OK | Public JSON API, no key | Free | Remote jobs worldwide | Must link back with a followed link and name Remote OK as source or API access is suspended. No logo use without written permission | Not documented in what I read (UNVERIFIED) | Ready after approval (endpoint answered) |
| Greenhouse Job Board API | Public JSON per company, no key for reading. Needs each company's board token | Free | Only companies you list, any country | Public read endpoints. Applying needs an API key and is out of scope (we never auto-submit) | "May be rate limited", no number | Ready after approval, needs a company list |
| Lever Postings API | Public JSON per company site, no key for reading (global and EU hosts) | Free | Only companies you list, any country | Public read. Create-application needs a key and is out of scope | GET limit not documented. POST apply limit 2/s | Ready after approval, needs a company list |
| EURES | No official public job-vacancy API found. Only a reverse-engineered, unofficial doc of the portal's internal calls | n/a | EU/EEA vacancies | Site re-use authorised with attribution to ELA, but the portal terms do not grant API access. Using internal calls is not authorised | n/a | Approval Required (ask ELA/EURES for access). Do not use the unofficial API |
| Arbeitnow (extra) | Public JSON, no key. DE/EU feed and a UK feed | Free. Commercial use needs a fee agreed with the owner | Europe (mostly ATS-sourced) and UK, has remote and visa_sponsorship flags | Commercial use needs contact and fee | Not documented | Ready after approval (endpoint answered). Commercial terms need confirming for a paid SaaS |
| Ashby, SmartRecruiters (extra) | Public per-company posting APIs (Ashby public, SmartRecruiters accepts API key or OAuth) | Free | Only companies you list | Not reviewed in detail | Not reviewed | Candidates for Phase 2b |
| Gulf job boards (Bayt, GulfTalent, NaukriGulf) | No official public job-search API found. Only unofficial scrapers and paid third-party resellers | n/a | Gulf | Scraping is not allowed under your rules | n/a | Unavailable |

## Fields each source gives (from official docs or the sample response)

- USAJOBS: title, organisation, locations, salary bands, schedule/offering type, grade, clearance, who may apply, hiring path, apply and position URIs, dates.
- Adzuna: title, description (truncated snippet), company, location (area hierarchy), lat/long, salary min/max with a predicted flag, contract time and type, category, created date, redirect_url.
- Jooble: keywords/location/radius/salary request; response gives title, location, snippet, salary, source, type, link, company, updated date (response format from the vendor's REST doc, not re-verified field by field).
- Remotive: id, url, title, company_name, category, job_type, publication_date, candidate_required_location, salary (text), HTML description.
- Remote OK: slug, id, epoch/date, company, position, tags, description, location, salary fields, url/apply URL.
- Greenhouse: id, title, location, absolute_url, first_published, updated_at, content (with `content=true`), departments, offices, pay ranges (with pay_transparency flag), data_compliance (GDPR).
- Lever: id, text, categories (location, commitment, team, department), country, workplaceType (on-site/remote/hybrid), salaryRange (currency, interval, min, max), hostedUrl, applyUrl, createdAt, descriptionPlain.
- Arbeitnow: slug, company_name, title, description, remote flag, url, tags, job_types, location, created_at.

## Expected cost

Direct cost for all recommended first sources is 0 USD. Real cost risk is legal: Adzuna (licence once this is a product that earns money), Arbeitnow (commercial fee), Remotive (private paid API if you outgrow the rules). If the product is a paid SaaS, only Greenhouse, Lever, USAJOBS and Remotive/Remote OK (with attribution) are clean today. I have not asked any vendor for anything.

## Gaps for your markets

- Gulf: no compliant bulk source found. Realistic options are per-company Greenhouse/Lever/Ashby/SmartRecruiters boards for Gulf employers you pick, or a formal data agreement with Bayt or GulfTalent (Approval Required).
- Europe: Arbeitnow plus company boards now, EURES only if ELA grants access.
- UK: Adzuna (licence) and Arbeitnow UK.
- US: USAJOBS (federal only), Remotive, Remote OK, company boards.
- Canada, Australia: Adzuna only (licence), plus company boards.

## Adapter design (same for every source)

One class per source implementing a common interface (fetch page, normalise, source id, polling interval, limits). Each adapter has an enabled flag, per-source interval and rate limit, retry with backoff, structured error log (source_scan_logs), health metric, and a status label. Attribution text and link-back stored per source and always rendered. Only real fetched jobs are ever stored. An adapter is marked Working only after a real fetch stored real jobs with a recorded test result.

## Recommendation

1. Start now (no credentials, free): Remotive (4 fetches/day, 24 h delay, attribution), Remote OK (attribution), Greenhouse and Lever (you give company slugs, include Gulf employers). 
2. Register for free keys: USAJOBS, then Jooble (one key per country). Needs your email/site details, so you or I via your approval.
3. Hold: Adzuna until you decide on a licence. EURES until access is requested. Arbeitnow until its commercial fee is clarified, though it is the best free Europe feed.
4. Drop: scraping Bayt, GulfTalent, NaukriGulf.

## Sources
- https://developer.usajobs.gov/api-reference/get-api-search
- https://developer.usajobs.gov/guides/authentication
- https://developer.usajobs.gov/guides/rate-limiting
- https://developer.adzuna.com/overview
- https://developer.adzuna.com/docs/search
- https://developer.adzuna.com/docs/terms_of_service
- https://jooble.org/api/about
- https://help.jooble.org/en/support/solutions/articles/60001448238-rest-api-documentation
- https://github.com/remotive-com/remote-jobs-api
- https://remotive.com/api/remote-jobs
- https://remoteok.com/api
- https://developers.greenhouse.io/job-board.html
- https://github.com/lever/postings-api
- https://eures.europa.eu/eures-legal-notice_en
- https://github.com/rorar/EURES-API-Documentation/blob/main/openapi.yaml (unofficial)
- https://www.arbeitnow.com/blog/job-board-api
- https://developers.ashbyhq.com/docs/public-job-posting-api
- https://developers.smartrecruiters.com/docs/posting-api
