# GAFI (Egypt) company data - research note (2026-12-03, research only per user instruction)

## What GAFI is
The General Authority for Investment and Free Zones (gafi.gov.eg) is Egypt's investment regulator and keeps the commercial registry-adjacent company data investors ask about.

## What I found
- GAFI publishes e-services for investors (company incorporation, inquiries) behind account login at gafi.gov.eg. There is NO documented public REST/bulk API for company lookup (UNVERIFIED beyond their public site; no developer portal found).
- Egypt's commercial registry itself is held by the Commercial Registry Authority (Ministry of Supply/Trade); no public API known (UNVERIFIED).
- Third-party Egyptian company directories exist (yellow.com.eg, Kompass Egypt) but are scraping-prohibited or licensed; out of scope under our rules.

## Options if Egyptian registry data matters
1. Manual/official route: ask GAFI about data access or a partnership (Approval Required; likely slow).
2. Coverage via what we already have: Egyptian employers hiring through Greenhouse/Lever/boards flow in via job ingestion; GLEIF covers Egyptian companies that hold an LEI (banks, larger corporates).
3. No scraping and no paid reseller without his explicit approval (standing rules).

## Recommendation
Keep GAFI as research-only. The directory covers Egypt through job ingestion + GLEIF today; revisit only if he wants to pursue an official agreement.
