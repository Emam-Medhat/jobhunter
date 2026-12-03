<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceHttp;

/**
 * France: API Recherche d'entreprises (annuaire-entreprises.data.gouv.fr). Free, NO API key (verified live
 * 2026-12-03: HTTP 200 without any auth). French-registered legal units only. Exact rate limit UNVERIFIED
 * (not published in headers), so use is on-demand only and 429 raises RateLimitedException via SourceHttp
 * and is never retried. Data: Etalab / INSEE Sirene, open licence.
 */
class FranceAnnuaire
{
    private const SEARCH = 'https://recherche-entreprises.api.gouv.fr/search';

    /** @return array{siren:string,legal_name:string,status:?string,country:string,city:?string,industry:?string,website:null}|null */
    public static function bySiren(string $siren): ?array
    {
        $siren = preg_replace('/\D/', '', $siren);
        if (mb_strlen($siren) !== 9) { return null; }
        $res = SourceHttp::get(self::SEARCH, ['q' => $siren, 'per_page' => 5]);
        foreach ($res->json('results') ?? [] as $r) {
            if (($r['siren'] ?? '') === $siren) {
                return self::map($r);
            }
        }

        return null;
    }

    /** @return array<int, array{siren:string,legal_name:string,status:?string}> */
    public static function search(string $name): array
    {
        $name = trim($name);
        if ($name === '') { return []; }
        $res = SourceHttp::get(self::SEARCH, ['q' => $name, 'per_page' => 5]);
        $out = [];
        foreach ($res->json('results') ?? [] as $r) {
            if (($r['siren'] ?? '') === '') { continue; }
            $m = self::map($r);
            if ($m['legal_name'] === '') { continue; }
            $out[] = ['siren' => $m['siren'], 'legal_name' => $m['legal_name'], 'status' => $m['status']];
        }

        return $out;
    }

    /** Map one search result to our company fields. */
    public static function map(array $r): array
    {
        return [
            'siren' => (string) ($r['siren'] ?? ''),
            'legal_name' => trim((string) ($r['nom_raison_sociale'] ?? '') ?: (string) ($r['nom_complet'] ?? '')),
            'status' => match ($r['etat_administratif'] ?? null) {   // INSEE: A = active unit, F = closed
                'A' => 'Active', 'F' => 'Closed', default => null,
            },
            'country' => 'France',   // the Sirene register covers French units only
            'city' => $r['siege']['libelle_commune'] ?? null,
            'industry' => isset($r['activite_principale']) && $r['activite_principale'] !== '' ? 'NAF '.$r['activite_principale'] : null,
            'website' => null,   // the register does not publish websites; never invent one
        ];
    }
}
