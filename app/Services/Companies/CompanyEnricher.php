<?php

namespace App\Services\Companies;

use App\Models\Company;
use App\Models\CompanyEnrichmentReview;
use Illuminate\Support\Facades\DB;

/**
 * Fills empty company fields from Wikidata or GLEIF. Never overwrites a value that is already set.
 * When several entities share the exact name, a country/domain/legal-ID check must single one out;
 * otherwise the case goes to the admin review queue and nothing is stored.
 */
class CompanyEnricher
{
    /** @return array{status:string,changed:string[]} status: enriched|no_match|already|needs_review */
    public static function enrich(Company $c, string $source, bool $force = false): array
    {
        abort_unless(in_array($source, ['wikidata', 'gleif'], true), 422);

        return $source === 'wikidata' ? self::wikidata($c, $force) : self::gleif($c, $force);
    }

    /** Applies the admin's explicit pick from the review queue. */
    public static function enrichWithId(Company $c, string $source, string $id): array
    {
        if ($source === 'wikidata') {
            $d = Wikidata::details($id);
            $fill = ['website' => $d['website'], 'country' => $d['country'], 'city' => $d['city'], 'industry' => $d['industry'], 'description' => $d['description'], 'employee_count' => $d['employees'], 'founded_year' => $d['founded_year']];

            $r = self::save($c, $fill, ['wikidata_qid' => $d['qid'], 'wikidata_enriched_at' => now()]);

            return self::resolveReview($c, 'wikidata', $r);
        }
        $m = Gleif::getByLei($id);
        abort_unless($m, 422, 'LEI not found');
        $fill = ['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city']];

        return self::resolveReview($c, 'gleif', self::save($c, $fill, ['lei' => $m['lei'], 'gleif_enriched_at' => now()]));
    }

    private static function resolveReview(Company $c, string $source, array $r): array
    {
        CompanyEnrichmentReview::where('company_id', $c->id)->where('source', $source)->where('status', 'pending')
            ->update(['status' => 'resolved', 'resolved_at' => now()]);

        return $r;
    }

    private static function wikidata(Company $c, bool $force): array
    {
        if ($c->wikidata_enriched_at && ! $force) { return ['status' => 'already', 'changed' => []]; }
        $matches = Wikidata::matches($c->name);
        if (! $matches) { return ['status' => 'no_match', 'changed' => []]; }
        if (count($matches) > 1) {
            $picked = self::disambiguateWikidata($c, array_slice($matches, 0, 3));
            if (! $picked) { return self::review($c, 'wikidata', $matches, 'Several Wikidata entities share this exact name and neither website nor country singles one out.'); }
            $qid = $picked['qid'];
        } else {
            $qid = $matches[0]['qid'];
        }
        $d = Wikidata::details($qid);
        $fill = ['website' => $d['website'], 'country' => $d['country'], 'city' => $d['city'], 'industry' => $d['industry'], 'description' => $d['description'], 'employee_count' => $d['employees'], 'founded_year' => $d['founded_year']];

        return self::save($c, $fill, ['wikidata_qid' => $qid, 'wikidata_enriched_at' => now()]);
    }

    /** Fetches details per candidate (only when a name is shared) and keeps one only if a website host or a known country singles it out. */
    private static function disambiguateWikidata(Company $c, array $matches): ?array
    {
        $best = null; $bestScore = 0; $tied = false;
        $host = self::host($c->website);
        foreach ($matches as $m) {
            $d = Wikidata::details($m['qid']);
            $score = 0;
            if ($host && self::host($d['website']) === $host) { $score += 2; }
            if ($c->country && $d['country'] && mb_strtolower($c->country) === mb_strtolower($d['country'])) { $score += 1; }
            if ($score > $bestScore) { $best = $m; $bestScore = $score; $tied = false; }
            elseif ($score === $bestScore && $score > 0) { $tied = true; }
        }

        return ($best && $bestScore > 0 && ! $tied) ? $best : null;
    }

    private static function gleif(Company $c, bool $force): array
    {
        if ($c->gleif_enriched_at && ! $force) { return ['status' => 'already', 'changed' => []]; }
        $matches = Gleif::matches($c->name);
        if (! $matches) { return ['status' => 'no_match', 'changed' => []]; }
        if (count($matches) > 1) {
            $picked = self::disambiguateGleif($c, $matches);
            if (! $picked) { return self::review($c, 'gleif', $matches, 'Several GLEIF records share this legal name and country does not single one out.'); }
            $m = $picked;
        } else {
            $m = $matches[0];
        }
        $fill = ['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city']];

        return self::save($c, $fill, ['lei' => $m['lei'], 'gleif_enriched_at' => now()]);
    }

    /** Country is the only legal-ID-level check we hold: the record's legal-address country must equal the company's known country. */
    private static function disambiguateGleif(Company $c, array $matches): ?array
    {
        if (! $c->country) { return null; }
        $hit = array_values(array_filter($matches, fn ($m) => self::sameCountry($c->country, $m['country'])));

        return count($hit) === 1 ? $hit[0] : null;
    }

    private static function sameCountry(?string $a, ?string $b): bool
    {
        if (! $a || ! $b) { return false; }
        $a = mb_strtolower($a); $b = mb_strtolower($b);
        $names = ['us' => 'united states', 'gb' => 'united kingdom', 'ae' => 'united arab emirates'];

        return $a === $b || ($names[$a] ?? $a) === $b || $a === ($names[$b] ?? $b);
    }

    private static function review(Company $c, string $source, array $candidates, string $reason): array
    {
        CompanyEnrichmentReview::updateOrCreate(
            ['company_id' => $c->id, 'source' => $source, 'status' => 'pending'],
            ['reason' => $reason, 'candidates' => $candidates]
        );

        return ['status' => 'needs_review', 'changed' => []];
    }

    private static function host(?string $url): ?string
    {
        $h = $url ? parse_url($url, PHP_URL_HOST) : null;

        return $h ? mb_strtolower((string) preg_replace('/^www\./', '', $h)) : null;
    }

    private static function save(Company $c, array $fill, array $meta): array
    {
        $changed = [];
        DB::transaction(function () use ($c, $fill, $meta, &$changed) {
            foreach ($fill as $k => $v) {
                if ($v !== null && $v !== '' && empty($c->$k)) { $c->$k = $v; $changed[] = $k; }
            }
            $c->forceFill($meta)->save();
        });

        return ['status' => 'enriched', 'changed' => $changed];
    }
}
