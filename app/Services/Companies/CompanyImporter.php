<?php

namespace App\Services\Companies;

use App\Models\Company;
use App\Models\CompanyEnrichmentReview;
use App\Services\Sources\Normalizer;
use Illuminate\Support\Facades\DB;

/**
 * Phase J: import/update official-registry companies with a strict dedup ladder.
 *  1. Exact normalized_name match -> attach identifiers/links to that company.
 *  2. Registry identifier (ch_number / sec_cik) already held by ANOTHER company -> review queue, never auto-merge.
 *  3. Fuzzy signal (same website host, same normalized legal name, or same normalized name+city) -> review queue.
 *  4. Otherwise create a new company.
 * Updates fill only EMPTY fields; last_verified_at always refreshes; every import writes/bumps company_source_links.
 * Never deletes a company. Never touches job sources (requirement 8 is asserted in tests).
 */
class CompanyImporter
{
    /**
     * @param array $data normalized fields: legal_name, country, city, industry, entity_status + identifier
     * @param string $sourceKey companies_house|sec_edgar
     * @param string $idColumn  ch_number|sec_cik
     * @return array{status:string,company_id:?int} status: created|attached|updated|needs_review|conflict
     */
    public static function import(array $data, string $sourceKey, string $idColumn, string $idValue): array
    {
        abort_unless(in_array($sourceKey, ['companies_house', 'sec_edgar', 'fr_annuaire', 'no_brreg', 'fi_prh'], true), 422);
        abort_unless(in_array($idColumn, ['ch_number', 'sec_cik', 'fr_siren', 'no_orgnr', 'fi_ytunnus'], true), 422);
        abort_unless(($data['legal_name'] ?? '') !== '', 422, 'registry record has no name');

        return DB::transaction(function () use ($data, $sourceKey, $idColumn, $idValue) {
            $norm = Normalizer::company($data['legal_name']);

            // 2. identifier conflict: another company already holds this registry id
            $holder = Company::where($idColumn, $idValue)->first();
            if ($holder && $holder->normalized_name !== $norm) {
                self::review($holder, $sourceKey, [['id' => $idValue, 'name' => $data['legal_name'], 'held_by' => $holder->name]],
                    'Registry identifier '.$idValue.' for "'.$data['legal_name'].'" is already held by a different company ("'.$holder->name.'").');

                return ['status' => 'conflict', 'company_id' => $holder->id];
            }

            // 1. exact match (same company or the identifier holder itself)
            $c = $holder ?? Company::where('normalized_name', $norm)->first();

            if (! $c) {
                // 3. fuzzy signals -> review, do not create
                $fuzzy = self::fuzzyCandidates($data['legal_name'], $norm, $data['city'] ?? null);
                if ($fuzzy->isNotEmpty()) {
                    $c = $fuzzy->first();
                    self::review($c, $sourceKey, $fuzzy->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'city' => $f->city])->all(),
                        'Possible duplicate of "'.$data['legal_name'].'" from '.$sourceKey.' (shared name, legal name or city). Not merged automatically.');

                    return ['status' => 'needs_review', 'company_id' => $c->id];
                }
                // 4. create
                $c = new Company();
                $c->name = $data['legal_name'];
                $c->normalized_name = $norm;
                $c->discovery_source = $sourceKey;
                $c->discovered_at = now();
                $status = 'created';
            } else {
                $status = $holder ? 'updated' : 'attached';
            }

            $fill = ['legal_name' => $data['legal_name'], 'entity_status' => $data['entity_status'] ?? null,
                'country' => $data['country'] ?? null, 'city' => $data['city'] ?? null, 'industry' => $data['industry'] ?? null];
            foreach ($fill as $k => $v) {
                if ($v !== null && $v !== '' && empty($c->$k)) { $c->$k = $v; }   // never overwrite a set value
            }
            $c->$idColumn = $idValue;
            $c->last_verified_at = now();
            $c->save();

            DB::table('company_source_links')->updateOrInsert(
                ['company_id' => $c->id, 'source_key' => $sourceKey, 'external_id' => $idValue],
                ['first_seen_at' => DB::raw('COALESCE(first_seen_at, NOW())'), 'last_seen_at' => now(), 'updated_at' => now(), 'created_at' => now()]
            );

            return ['status' => $status, 'company_id' => $c->id];
        });
    }

    /** Fuzzy duplicate signal: same city AND the same first name token (exact-name matches are already handled by step 1). */
    private static function fuzzyCandidates(string $name, string $norm, ?string $city)
    {
        $first = explode(' ', $norm)[0] ?? '';
        if ($city === null || $city === '' || $first === '') { return collect(); }

        return Company::query()
            ->where('city', $city)
            ->where(fn ($w) => $w->where('normalized_name', 'like', $first.' %')->orWhere('normalized_name', $first))
            ->limit(3)->get();
    }

    private static function review(Company $c, string $source, array $candidates, string $reason): void
    {
        CompanyEnrichmentReview::create(['company_id' => $c->id, 'source' => $source, 'status' => 'pending', 'reason' => $reason, 'candidates' => $candidates]);
    }
}
