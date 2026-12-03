# Company data sources: cost and terms (Phase J pre-code report, 2026-12-02)

Prepared per the user's item 5 before any Phase J code. Only real, verified facts are stated; anything not re-confirmed is marked UNVERIFIED.

## Already integrated (Phase D, real verified fetches, CC0)

| Source | Cost | Terms | Status |
|---|---|---|---|
| Wikidata | Free | CC0 1.0 - public domain dedication, no attribution legally required (we still attribute). Licensing page fetched live 2026-12-02. | Working (Phase D, real fetches verified) |
| GLEIF (LEI records) | Free | CC0 per GLEIF's licensing (verified at Phase D integration). API live-checked 2026-12-02 (HTTP 200). Registry-grade: legal name, LEI, address, entity status. | Working (Phase D) |

## Researched and deferred by the user (Telegram 47579301, Dec 2)

| Source | Cost | Terms | Status |
|---|---|---|---|
| OpenCorporates | From GBP 2,250/yr (Essentials, 500 calls/month); Starter GBP 6,600/yr; Basic GBP 12,000/yr (their pricing page, read 2026-12-02) | Free access only for journalists/NGOs/academics (public benefit); commercial use requires a paid subscriber contract; terms read 2026-12-02 | Deferred by user decision; no subscription, no paid calls made |

## Candidate additions (research only, NOT integrated, no cost incurred)

| Source | Cost | Terms | Fit |
|---|---|---|---|
| Companies House (UK) | Free | Official REST API, free key, public register data; dev hub reachable 2026-12-02. Fair-use rate limits apply (exact current limit UNVERIFIED) | Strong for UK-registered companies; adds registration numbers/officers |
| SEC EDGAR (US) | Free | US government public filings, fair access policy (declared User-Agent, max 10 req/s) | US public companies only; officer/filing data |
| Crunchbase | Paid (pricing UNVERIFIED - not re-checked today) | Commercial licence required | Startup coverage; evaluate only if budget approved |
| National registries (e.g. Egypt GAFI) | UNVERIFIED | No known public API (UNVERIFIED) | Would matter for local MENA employers; needs manual research |

## Phase P additions (integrated 2026-12-03, all KEYLESS, verified with one real fetch + DB write each)

| Source | Cost | Terms | Status |
|---|---|---|---|
| France: API Recherche d'entreprises (annuaire-entreprises.data.gouv.fr / INSEE Sirene) | Free, NO key (live-verified 2026-12-03) | French government open data (Etalab); exact rate limit UNVERIFIED (not in headers) - on-demand use only | Working: real import TotalEnergies Marketing France, SIREN 531680445 (company #120) |
| Norway: Bronnoysund Register Centre, Enhetsregisteret open API (data.brreg.no) | Free, NO key (live-verified 2026-12-03) | Norwegian government open data (NLOD); rate limit UNVERIFIED - on-demand use only | Working: real import Equinor ASA, org.nr 923609016 (company #121) |
| Finland: PRH open data YTJ API v3 (avoindata.prh.fi) | Free, NO key (live-verified 2026-12-03) | CC BY 4.0 per the API's own OpenAPI document (attribution required; the company page links the YTJ record); rate limit UNVERIFIED - on-demand use only | Working: real import Nokia Oyj, Business ID 0112038-9 (company #122) |

Field-meaning verifications (official sources, 2026-12-03): Finnish Business ID status codes from PRH's own code list endpoint (STATUS3: 1 Pending, 2 Valid, 5 Invalidated); French etat_administratif A/F = active/closed (INSEE); Norwegian status derived from konkurs/underAvvikling flags. Human-page URLs verified live: annuaire-entreprises.data.gouv.fr/entreprise/{siren}, virksomhet.brreg.no/nb/oppslag/enheter/{orgnr} (HTTP 200), tietopalvelu.ytj.fi/yritys/{id} (HTTP 200).

## Recommendation
1. Keep Wikidata + GLEIF as the enrichment backbone (free, CC0, already Working with real verified fetches).
2. If more registry-grade coverage is wanted, add Companies House (free, official) as the next integration - it needs no paid approval.
3. Keep OpenCorporates deferred per his decision.
4. Do not pursue Crunchbase or any paid source without his explicit approval (item 4).

No code was written for Phase J. No paid or external subscription was activated.
