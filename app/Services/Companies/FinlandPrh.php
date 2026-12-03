<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceHttp;

/**
 * Finland: PRH / Finnish Patent and Registration Office open data YTJ API v3 (avoindata.prh.fi). Free, NO API
 * key (verified live 2026-12-03: HTTP 200 without any auth). Licence CC BY 4.0 per the API's own OpenAPI
 * document (attribution required - the company page links the YTJ record). Finnish-registered companies only.
 * Rate limit UNVERIFIED (not published in headers), so use is on-demand only; 429 raises
 * RateLimitedException via SourceHttp and is never retried.
 */
class FinlandPrh
{
    private const API = 'https://avoindata.prh.fi/opendata-ytj-api/v3/companies';

    /** @return array{business_id:string,legal_name:string,status:?string,country:string,city:?string,industry:?string,website:?string}|null */
    public static function byBusinessId(string $id): ?array
    {
        $id = trim($id);
        if (! preg_match('/^\d{7}-\d$/', $id)) { return null; }
        $res = SourceHttp::get(self::API, ['businessId' => $id]);
        $j = $res->json('companies')[0] ?? null;
        if (! is_array($j)) { return null; }

        return self::map($j);
    }

    /** @return array<int, array{business_id:string,legal_name:string,status:?string}> */
    public static function search(string $name): array
    {
        $name = trim($name);
        if ($name === '') { return []; }
        $res = SourceHttp::get(self::API, ['name' => $name]);
        $out = [];
        foreach (array_slice($res->json('companies') ?? [], 0, 5) as $c) {
            $m = self::map($c);
            if ($m['business_id'] === '' || $m['legal_name'] === '') { continue; }
            $out[] = ['business_id' => $m['business_id'], 'legal_name' => $m['legal_name'], 'status' => $m['status']];
        }

        return $out;
    }

    /** Map one company payload to our company fields. */
    public static function map(array $c): array
    {
        $name = '';
        foreach ($c['names'] ?? [] as $n) {   // current trading name: type 1 (name), no endDate
            if (($n['type'] ?? '') === '1' && empty($n['endDate'])) { $name = $n['name']; break; }
        }
        if ($name === '') { $name = $c['names'][0]['name'] ?? ''; }

        // Business ID status per PRH's own code list (STATUS3, fetched live 2026-12-03): 1 Pending, 2 Valid, 5 Invalidated.
        $status = match ((string) ($c['status'] ?? '')) { '1' => 'Pending', '2' => 'Valid', '5' => 'Business ID invalidated', default => null };

        $city = null;
        foreach ($c['addresses'] ?? [] as $a) {
            $offices = $a['postOffices'] ?? [];
            $pick = null;
            foreach ($offices as $o) { if (($o['languageCode'] ?? '') === '1') { $pick = $o; break; } }   // Finnish name first
            $pick = $pick ?? $offices[0] ?? null;
            if ($pick && ($pick['city'] ?? '') !== '') { $city = mb_convert_case(mb_strtolower($pick['city']), MB_CASE_TITLE); break; }
        }

        $industry = null;
        foreach ($c['mainBusinessLine']['descriptions'] ?? [] as $d) {
            if (($d['languageCode'] ?? '') === '3') { $industry = $d['description']; break; }   // English
        }

        $site = trim((string) ($c['website']['url'] ?? ''));

        return [
            'business_id' => (string) ($c['businessId']['value'] ?? ''),
            'legal_name' => trim($name),
            'status' => $status,
            'country' => 'Finland',   // the Finnish trade register covers Finnish companies only
            'city' => $city,
            'industry' => $industry,
            'website' => $site !== '' ? $site : null,   // published by the company itself to the register
        ];
    }
}
