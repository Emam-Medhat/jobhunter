# OpenCorporates: cost, licence and coverage report (2026-12-02)

Prepared for the user's decision. OpenCorporates is NOT integrated; this is research only.

## What it is
The largest open legal-entity database: over 200 million companies (their own figure, https://api.opencorporates.com/), collected from primary public registries, with sources and provenance per record.

## Licence and terms
Source: https://opencorporates.com/terms-of-use-2/ (read 2026-12-02).
- Free website access is for personal use only, not for the benefit of a company.
- Free data products (including API) for "Permitted Users": journalists, NGOs and academics doing public-benefit research. A commercial job platform does not qualify.
- Anyone else needs a paid subscriber contract. The terms explicitly say that using the data without being a Permitted User or Subscriber is a violation of their rights.
- Even Permitted Users may not scrape or extract large volumes; the API or bulk products are the sanctioned route.
- Their open-data option is share-alike attribution; commercial use is covered by the paid contract.

## Cost (self-serve API, https://opencorporates.com/pricing/, read 2026-12-02)
- Essentials: £2,250/year (£225/month): 500 API calls/month, 200/day.
- Starter: £6,600/year (£660/month): 2,500 calls/month, 500/day.
- Basic: £12,000/year (£1,200/month): 5,000 calls/month, 1,000/day.
- Enterprise: bespoke (bulk delivery + API).
- Free at-scale access exists for public-benefit projects at their discretion; this project would need to apply and is commercial in aim.

## Coverage
- 200M+ companies across many jurisdictions, registry-grade (registration numbers, jurisdiction, officers where available). Coverage depth varies by jurisdiction; they publish a live coverage list.
- Strong for formally registered companies. Weak for startups and informal employers, which are common in our job data.

## Fit for Global Job Hunter
- We currently have ~hundreds of distinct companies from jobs. One enrichment pass would burn a large share of the Essentials 500 calls/month; ongoing refreshes would not fit.
- GLEIF already gives registry-grade legal-entity data (LEI, legal name, address, status) free under CC0, and Wikidata adds public-company profiles under CC0. Both are integrated in Phase D with real verified fetches.
- What OpenCorporates would add: registration numbers for companies without an LEI, officer/director data, and broader registry coverage in jurisdictions where LEI adoption is low (including parts of MENA).

## Recommendation
Do not subscribe now. Wikidata + GLEIF cover the profile need at no cost with CC0 terms. Revisit OpenCorporates only if we need registry-grade data (registration numbers, officers) for companies that have no LEI, and budget for at least the Starter tier or apply for public-benefit access.

Decision left to the user.
