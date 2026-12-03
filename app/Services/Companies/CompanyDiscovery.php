<?php

namespace App\Services\Companies;

use App\Models\Company;
use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceHttp;

/**
 * Discovers companies from permitted sources (Wikidata and GLEIF, both CC0) whether or not they are hiring.
 * Every discovered row carries its provenance (discovery_source + discovered_at + the source id).
 */
class CompanyDiscovery
{
    /** Wikidata country item ids for --country codes. */
    public const COUNTRIES = ['EG' => 'Q79', 'AE' => 'Q878', 'SA' => 'Q851', 'QA' => 'Q846', 'KW' => 'Q817', 'BH' => 'Q398', 'OM' => 'Q842', 'US' => 'Q30', 'GB' => 'Q145', 'DE' => 'Q183', 'IN' => 'Q668', 'CA' => 'Q16', 'FR' => 'Q142', 'NL' => 'Q55'];

    /** @return array<int, array{name:string,qid:string,website:?string,country:?string,founded_year:?int}> */
    public static function wikidata(string $countryCode, int $limit): array
    {
        $qid = self::COUNTRIES[strtoupper($countryCode)] ?? abort(422, 'Unknown country code for Wikidata discovery: '.$countryCode);
        $sparql = 'SELECT ?item ?itemLabel ?website ?countryLabel ?inception WHERE {'
            .' ?item wdt:P31/wdt:P279* wd:Q4830453 . ?item wdt:P17 wd:'.$qid.' .'
            .' OPTIONAL { ?item wdt:P856 ?website } OPTIONAL { ?item wdt:P571 ?inception }'
            .' SERVICE wikibase:label { bd:serviceParam wikibase:language "en". ?item rdfs:label ?itemLabel. ?item wdt:P17 ?country2. ?country2 rdfs:label ?countryLabel. }'
            .' } LIMIT '.(int) $limit;
        $res = SourceHttp::get('https://query.wikidata.org/sparql', ['query' => $sparql, 'format' => 'json'], ['User-Agent' => 'GlobalJobHunter/0.1 (company directory discovery; contact: site admin)', 'Accept' => 'application/sparql-results+json']);
        $out = [];
        foreach ($res->json('results.bindings') ?? [] as $b) {
            $out[] = [
                'name' => $b['itemLabel']['value'] ?? '',
                'qid' => basename($b['item']['value'] ?? ''),
                'website' => $b['website']['value'] ?? null,
                'country' => $b['countryLabel']['value'] ?? null,
                'founded_year' => isset($b['inception']['value']) ? (int) substr($b['inception']['value'], 0, 4) : null,
            ];
        }

        return array_values(array_filter($out, fn ($r) => $r['name'] !== '' && str_starts_with($r['qid'], 'Q')));
    }

    /** @return array<int, array{name:string,lei:string,country:?string,city:?string,status:?string,legal_name:string}> */
    public static function gleif(string $countryCode, int $limit): array
    {
        $res = SourceHttp::get('https://api.gleif.org/api/v1/lei-records', ['filter[entity.legalAddress.country]' => strtoupper($countryCode), 'page[size]' => min($limit, 200)]);
        $out = [];
        foreach ($res->json('data') ?? [] as $r) {
            $a = $r['attributes'] ?? [];
            $legal = $a['entity']['legalName']['name'] ?? '';
            if ($legal === '') { continue; }
            $out[] = ['name' => $legal, 'legal_name' => $legal, 'lei' => $r['id'] ?? '', 'country' => $a['entity']['legalAddress']['country'] ?? null, 'city' => $a['entity']['legalAddress']['city'] ?? null, 'status' => $a['registration']['registrationStatus'] ?? null];
        }

        return $out;
    }

    /** Imports discovered rows as companies with provenance. Existing names are left untouched. @return array{created:int,existing:int} */
    public static function import(string $source, array $rows): array
    {
        $created = 0; $existing = 0;
        foreach ($rows as $r) {
            $norm = Normalizer::company($r['name']);
            $c = Company::where('normalized_name', $norm)->first();
            if ($c) { $existing++; continue; }
            Company::create(array_filter([
                'name' => mb_substr($r['name'], 0, 190), 'normalized_name' => $norm,
                'website' => $source === 'wikidata' ? \App\Services\Applications\ApplicationTracker::safeUrl($r['website'] ?? null) : null,
                'country' => $r['country'] ?? null, 'city' => $r['city'] ?? null,
                'legal_name' => $r['legal_name'] ?? null, 'entity_status' => $r['status'] ?? null,
                'founded_year' => $r['founded_year'] ?? null,
                'wikidata_qid' => $r['qid'] ?? null, 'wikidata_enriched_at' => isset($r['qid']) ? now() : null,
                'lei' => $r['lei'] ?? null, 'gleif_enriched_at' => isset($r['lei']) ? now() : null,
                'discovery_source' => $source, 'discovered_at' => now(),
            ], fn ($v) => $v !== null));
            $created++;
        }

        return ['created' => $created, 'existing' => $existing];
    }
}
