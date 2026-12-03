<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\RequestException;

/**
 * Norway: Brønnøysund Register Centre open data (data.brreg.no Enhetsregisteret API). Free, NO API key
 * (verified live 2026-12-03: HTTP 200 without any auth). Norwegian-registered entities only. Rate limit
 * UNVERIFIED (not published in response headers), so use is on-demand only; 429 raises
 * RateLimitedException via SourceHttp and is never retried. Data: Norwegian government open data (NLOD).
 */
class NorwayBrreg
{
    private const API = 'https://data.brreg.no/enhetsregisteret/api/enheter';

    /** @return array{orgnr:string,legal_name:string,status:?string,country:string,city:?string,industry:?string,website:?string}|null */
    public static function byOrgnr(string $orgnr): ?array
    {
        $orgnr = preg_replace('/\D/', '', $orgnr);
        if (mb_strlen($orgnr) !== 9) { return null; }
        try {
            $res = SourceHttp::get(self::API.'/'.$orgnr);
        } catch (RequestException $e) {
            if ($e->response->status() === 404) { return null; }
            throw $e;
        }
        $j = $res->json();
        if (! is_array($j) || ($j['navn'] ?? '') === '') { return null; }

        return self::map($j);
    }

    /** @return array<int, array{orgnr:string,legal_name:string,status:?string}> */
    public static function search(string $name): array
    {
        $name = trim($name);
        if ($name === '') { return []; }
        $res = SourceHttp::get(self::API, ['navn' => $name, 'size' => 5]);
        $out = [];
        foreach ($res->json('_embedded.enheter') ?? [] as $e) {
            if (($e['organisasjonsnummer'] ?? '') === '' || ($e['navn'] ?? '') === '') { continue; }
            $m = self::map($e);
            $out[] = ['orgnr' => $m['orgnr'], 'legal_name' => $m['legal_name'], 'status' => $m['status']];
        }

        return $out;
    }

    /** Map one enhet payload to our company fields. */
    public static function map(array $j): array
    {
        $status = null;
        if (! empty($j['konkurs'])) { $status = 'In bankruptcy'; }
        elseif (! empty($j['underAvvikling']) || ! empty($j['underTvangsavviklingEllerTvangsopplosning'])) { $status = 'Under liquidation'; }
        elseif (isset($j['konkurs'])) { $status = 'Active'; }

        $addr = $j['forretningsadresse'] ?? [];
        $site = trim((string) ($j['hjemmeside'] ?? ''));

        return [
            'orgnr' => (string) ($j['organisasjonsnummer'] ?? ''),
            'legal_name' => trim((string) ($j['navn'] ?? '')),
            'status' => $status,
            'country' => 'Norway',   // Enhetsregisteret covers Norwegian entities only
            'city' => isset($addr['kommune']) ? mb_convert_case(mb_strtolower((string) $addr['kommune']), MB_CASE_TITLE) : null,
            'industry' => $j['naeringskode1']['beskrivelse'] ?? null,
            'website' => $site !== '' ? $site : null,   // published by the entity itself to the register
        ];
    }
}
