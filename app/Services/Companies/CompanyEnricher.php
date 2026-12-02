<?php

namespace App\Services\Companies;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/** Fills empty company fields from Wikidata or GLEIF. Never overwrites a value that is already set. */
class CompanyEnricher
{
    /** @return array{status:string,changed:string[]} status: enriched|no_match|already */
    public static function enrich(Company $c, string $source, bool $force = false): array
    {
        abort_unless(in_array($source, ['wikidata', 'gleif'], true), 422);

        return $source === 'wikidata' ? self::wikidata($c, $force) : self::gleif($c, $force);
    }

    private static function wikidata(Company $c, bool $force): array
    {
        if ($c->wikidata_enriched_at && ! $force) { return ['status' => 'already', 'changed' => []]; }
        $m = Wikidata::match($c->name);
        if (! $m) { return ['status' => 'no_match', 'changed' => []]; }
        $d = Wikidata::details($m['qid']);
        $fill = ['website' => $d['website'], 'country' => $d['country'], 'city' => $d['city'], 'industry' => $d['industry'], 'description' => $d['description'], 'employee_count' => $d['employees'], 'founded_year' => $d['founded_year']];

        return self::save($c, $fill, ['wikidata_qid' => $d['qid'], 'wikidata_enriched_at' => now()]);
    }

    private static function gleif(Company $c, bool $force): array
    {
        if ($c->gleif_enriched_at && ! $force) { return ['status' => 'already', 'changed' => []]; }
        $m = Gleif::match($c->name);
        if (! $m) { return ['status' => 'no_match', 'changed' => []]; }
        $fill = ['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city']];

        return self::save($c, $fill, ['lei' => $m['lei'], 'gleif_enriched_at' => now()]);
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
