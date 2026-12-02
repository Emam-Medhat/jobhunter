<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceHttp;

/**
 * GLEIF API lookups (data licence: CC0 per the LEI Data Terms of Use, section II.3,
 * https://www.gleif.org/en/meta/lei-data-terms-of-use). Keyless, rate-limited; 429 raises RateLimitedException.
 * Conservative matching: the legal name must match our company name after stripping legal suffixes.
 */
class Gleif
{
    private const API = 'https://api.gleif.org/api/v1/lei-records';
    private const SUFFIXES = ['inc', 'incorporated', 'llc', 'ltd', 'limited', 'gmbh', 'ag', 'sa', 'sas', 'bv', 'nv', 'plc', 'corp', 'corporation', 'company', 'co', 'pte', 'pty', 'sarl', 'fz', 'fzco', 'dmcc', 'pjsc', 'psc', 'qpsc', 'ojsc', 'jsc'];

    /** @return array{lei:string,legal_name:string,country:?string,city:?string,status:?string}|null */
    public static function match(string $name): ?array
    {
        $res = SourceHttp::get(self::API, ['filter[entity.names]' => $name, 'page[size]' => 5]);
        $want = self::norm($name);
        foreach ($res->json('data') ?? [] as $r) {
            $a = $r['attributes'] ?? [];
            $legal = $a['entity']['legalName']['name'] ?? '';
            if ($legal === '' || self::norm($legal) !== $want) { continue; }

            return [
                'lei' => $r['id'] ?? ($a['lei'] ?? ''),
                'legal_name' => $legal,
                'country' => $a['entity']['legalAddress']['country'] ?? null,
                'city' => $a['entity']['legalAddress']['city'] ?? null,
                'status' => $a['registration']['registrationStatus'] ?? ($a['entity']['status'] ?? null),
            ];
        }

        return null;
    }

    private static function norm(string $s): string
    {
        $words = preg_split('/[^a-z0-9]+/i', strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_filter($words, fn ($w) => ! in_array($w, self::SUFFIXES, true)));

        return implode('', $words);
    }
}
