<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceCredentials;
use App\Services\Sources\SourceHttp;

/**
 * Companies House (UK) public REST API. Free key required (HTTP basic auth: key as username, empty password).
 * Rate limit must be re-verified from the official docs before heavy use (historically 600 req / 5 min / key);
 * 429 raises RateLimitedException via SourceHttp and is never retried. UK-registered companies only.
 */
class CompaniesHouse
{
    private const API = 'https://api.company-information.service.gov.uk';

    public static function configured(): bool
    {
        return SourceCredentials::has('companies_house', 'key');
    }

    /** @return array<int, array{number:string,legal_name:string,status:?string}> */
    public static function search(string $name): array
    {
        $res = SourceHttp::get(self::API.'/search/companies', ['q' => $name, 'items_per_page' => 5], self::auth());
        $out = [];
        foreach ($res->json('items') ?? [] as $i) {
            if (($i['company_number'] ?? '') === '' || ($i['title'] ?? '') === '') { continue; }
            $out[] = ['number' => $i['company_number'], 'legal_name' => $i['title'], 'status' => $i['company_status'] ?? null];
        }

        return $out;
    }

    /** @return array{number:string,legal_name:string,status:?string,country:?string,city:?string,industry:?string}|null */
    public static function profile(string $number): ?array
    {
        $number = mb_strtoupper(trim($number));
        if ($number === '') { return null; }
        $res = SourceHttp::get(self::API.'/company/'.rawurlencode($number), [], self::auth());
        $j = $res->json();
        if (! is_array($j) || empty($j['company_name'])) { return null; }
        $addr = $j['registered_office_address'] ?? [];

        return [
            'number' => $j['company_number'] ?? $number,
            'legal_name' => $j['company_name'],
            'status' => $j['company_status'] ?? null,
            'country' => self::country($addr['country'] ?? null),
            'city' => $addr['locality'] ?? null,
            'industry' => isset($j['sic_codes'][0]) ? 'SIC '.$j['sic_codes'][0] : null,
        ];
    }

    private static function country(?string $c): ?string
    {
        // CH returns values like "United Kingdom", "England", "Wales", "Scotland", "Northern Ireland"
        if ($c === null || $c === '') { return null; }

        return in_array($c, ['England', 'Wales', 'Scotland', 'Northern Ireland'], true) ? 'United Kingdom' : $c;
    }

    private static function auth(): array
    {
        // Basic auth: the key is the username with an empty password (per CH docs).
        return ['Authorization' => 'Basic '.base64_encode(SourceCredentials::get('companies_house', 'key').':')];
    }
}
