<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceHttp;

/**
 * Wikidata lookups (data licence: CC0, https://www.wikidata.org/wiki/Wikidata:Copyright).
 * Conservative matching: only an exact (case/punctuation-insensitive) label match is accepted,
 * so we never attach another company's data to ours.
 */
class Wikidata
{
    private const API = 'https://www.wikidata.org/w/api.php';
    private const UA = 'GlobalJobHunter/0.1 (company directory enrichment; contact: site admin)';

    /** @return array<int, array{qid:string,label:string,description:string}> */
    public static function search(string $name): array
    {
        $res = SourceHttp::get(self::API, ['action' => 'wbsearchentities', 'search' => $name, 'language' => 'en', 'uselang' => 'en', 'format' => 'json', 'type' => 'item', 'limit' => 5], ['User-Agent' => self::UA]);
        $out = [];
        foreach ($res->json('search') ?? [] as $r) {
            $out[] = ['qid' => $r['id'] ?? '', 'label' => $r['label'] ?? '', 'description' => $r['description'] ?? ''];
        }

        return array_values(array_filter($out, fn ($r) => $r['qid'] !== '' && $r['label'] !== ''));
    }

    /** All candidates whose label matches the company name exactly (ignoring case and punctuation). */
    public static function matches(string $name): array
    {
        $want = self::norm($name);

        return array_values(array_filter(self::search($name), fn ($c) => self::norm($c['label']) === $want));
    }

    /** Picks the candidate whose label matches the company name exactly (ignoring case and punctuation), or null. */
    public static function match(string $name): ?array
    {
        return self::matches($name)[0] ?? null;
    }

    /**
     * Fetches the profile fields we store. Two requests: the entity, then labels for related items.
     *
     * @return array{qid:string,label:string,description:?string,website:?string,country:?string,city:?string,industry:?string,employees:?int,founded_year:?int}
     */
    public static function details(string $qid): array
    {
        $res = SourceHttp::get(self::API, ['action' => 'wbgetentities', 'ids' => $qid, 'props' => 'claims|labels|descriptions', 'languages' => 'en', 'format' => 'json'], ['User-Agent' => self::UA]);
        $e = $res->json("entities.$qid") ?? [];
        $claims = $e['claims'] ?? [];
        $rel = [];
        foreach (['P17' => 'country', 'P159' => 'city', 'P452' => 'industry'] as $p => $k) {
            $id = $claims[$p][0]['mainsnak']['datavalue']['value']['id'] ?? null;
            if ($id) { $rel[$id] = $k; }
        }
        $labels = [];
        if ($rel) {
            $r2 = SourceHttp::get(self::API, ['action' => 'wbgetentities', 'ids' => implode('|', array_keys($rel)), 'props' => 'labels', 'languages' => 'en', 'format' => 'json'], ['User-Agent' => self::UA]);
            foreach ($r2->json('entities') ?? [] as $id => $row) { $labels[$id] = $row['labels']['en']['value'] ?? null; }
        }
        $get = fn (string $p) => ($id = ($claims[$p][0]['mainsnak']['datavalue']['value']['id'] ?? null)) ? ($labels[$id] ?? null) : null;
        $inception = $claims['P571'][0]['mainsnak']['datavalue']['value']['time'] ?? null;
        $employees = $claims['P1128'][0]['mainsnak']['datavalue']['value']['amount'] ?? null;

        return [
            'qid' => $qid,
            'label' => $e['labels']['en']['value'] ?? $qid,
            'description' => $e['descriptions']['en']['value'] ?? null,
            'website' => $claims['P856'][0]['mainsnak']['datavalue']['value'] ?? null,
            'country' => $get('P17'),
            'city' => $get('P159'),
            'industry' => $get('P452'),
            'employees' => $employees !== null ? (int) ltrim($employees, '+') : null,
            'founded_year' => $inception ? (int) substr($inception, 1, 4) : null,
        ];
    }

    private static function norm(string $s): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $s));
    }
}
