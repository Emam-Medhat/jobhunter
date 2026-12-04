# Search engine visibility: what is indexed, what is not, and why

Written Dec 4, 2026. This records a decision, so nobody has to re-litigate it from memory.

## The short version

Only the landing page, the sign-in page and the register page are crawlable. Job pages, company pages and everything else stay behind the sign-in wall, carry `noindex, nofollow`, and therefore carry **no JobPosting structured data**. That is deliberate, not an oversight.

## Why

Publishing job postings publicly means redistributing other people's data. I read the terms of every source before turning anything public, and none of them clearly permits a third-party aggregator to republish its postings:

- **Greenhouse Job Board API** - documented as a way to embed one company's own board; no redistribution grant, and the terms page returned 404 on the URLs tried.
- **Lever Postings API** - its own documentation says it is designed to help you create *your* company's job site, lists "job postings for your company", and notes it does not support cross-origin requests from sites outside the company's domains. That is the company's own site, not an aggregator.
- **Himalayas** - terms explicitly forbid automated gathering and forbid passing listings to job boards or aggregators, including through JobPosting structured data.
- **We Work Remotely** - terms page returns 403 to non-browser requests, so permission could not be read.
- **Arbeitnow** - free public API, link back appreciated, but **commercial use needs their agreement first**.
- **SmartRecruiters, Workable, Ashby, Recruitee, Personio** - per-company board APIs written for the company's own site.

Faking eligibility would have been easy: emit the markup, list the pages, and let a search engine index data we have no right to publish. It is not worth the risk to him.

## What is in place now

- `GET /sitemap.xml` - the landing page, sign-in and register only.
- `robots.txt` - disallows the signed-in areas and points at the sitemap. **Its `Sitemap:` line still contains a placeholder host**; set it to the real deploy URL.
- Canonical and Open Graph tags on the landing page.
- `noindex, nofollow` plus a canonical on every signed-in page.
- A per-source `public_visible` column on `sources`, **default off**, and a test that no source ships public.

## What would change this

1. Obtain written permission from a source that explicitly allows third-party redistribution of its postings (for Arbeitnow: agreement for commercial use of their free API, with a link back).
2. Flip `public_visible` on that source row only.
3. Then, and only then, add: a public job page route that renders title, company, location, description, source and date with the apply button sending guests to sign in; sitemap entries for exactly those pages; and JobPosting JSON-LD built only from stored fields, with a test that the JSON-LD matches the row and that a signed-out visitor gets a 200.

The flag exists so that step 3 is a small, contained change rather than a rewrite. Until step 1 happens, nothing is public.

## What he has to do

- Set the real host in `robots.txt`.
- If he wants public job pages: get a source's written permission, then tell me which one, and I will do steps 2 and 3 for that source alone.
