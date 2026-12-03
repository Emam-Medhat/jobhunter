<?php

namespace App\Services\Companies;

use App\Services\Sources\SourceHttp;
use Illuminate\Support\Facades\Cache;

/**
 * SEC EDGAR public-company data (free, US government, fair-access policy: declared User-Agent, max 10 req/s -
 * we stay far under that; 429 raises RateLimitedException via SourceHttp). US public companies only.
 * Verified live 2026-12-02: data.sec.gov answers 200 with a declared UA and blocks anonymous requests.
 */
class SecEdgar
{
    private const SUBMISSIONS = 'https://data.sec.gov/submissions/CIK%s.json';
    private const TICKERS = 'https://www.sec.gov/files/company_tickers.json';

    /** SEC fair access requires a declared User-Agent with contact; a bare product UA gets 403 on www.sec.gov. */
    private static function ua(): array
    {
        return ['User-Agent' => 'GlobalJobHunter/0.1 (contact: '.(config('mail.from.address') ?? 'admin@localhost').')'];
    }

    /** @return array{cik:string,legal_name:string,tickers:array,country:?string,city:?string,industry:?string,website:null}|null */
    public static function byCik(string $cik): ?array
    {
        $cik = str_pad(preg_replace('/\D/', '', $cik), 10, '0', STR_PAD_LEFT);
        if ($cik === '0000000000') { return null; }
        $res = SourceHttp::get(sprintf(self::SUBMISSIONS, $cik), [], self::ua());
        $j = $res->json();
        if (! is_array($j) || empty($j['name'])) { return null; }

        return self::map($j);
    }

    /** @return array{cik:string,legal_name:string,tickers:array,country:?string,city:?string,industry:?string,website:null}|null */
    public static function byTicker(string $ticker): ?array
    {
        $ticker = mb_strtoupper(trim($ticker));
        if ($ticker === '') { return null; }
        $list = Cache::remember('sec-edgar-tickers', 86400, function () {
            return SourceHttp::get(self::TICKERS, [], self::ua())->json() ?? [];
        });
        foreach ($list as $row) {
            if (mb_strtoupper($row['ticker'] ?? '') === $ticker) {
                return self::byCik((string) ($row['cik_str'] ?? ''));
            }
        }

        return null;
    }

    /** Map an EDGAR submissions payload to our company fields. */
    public static function map(array $j): array
    {
        $addr = $j['addresses']['business'] ?? [];

        return [
            'cik' => (string) ($j['cik'] ?? ''),
            'legal_name' => $j['name'] ?? '',
            'tickers' => array_values($j['tickers'] ?? []),
            'country' => self::countryName($addr['country'] ?? null) ?? (! empty($addr['stateOrCountry']) && empty($addr['isForeignLocation']) ? 'United States' : null),   // EDGAR omits country on US addresses; stateOrCountry holds the US state
            'city' => $addr['city'] ?? null,
            'industry' => $j['sicDescription'] ?? null,
            'website' => null,   // EDGAR does not publish the corporate site; never invent one
        ];
    }

    /** EDGAR states are US state codes; a missing country on a US address means United States. */
    private static function countryName(?string $c): ?string
    {
        if ($c === null || $c === '') { return null; }
        if (mb_strlen($c) === 2 && mb_strtoupper($c) === $c) {
            return $c === 'US' ? 'United States' : $c;   // keep the code if we cannot name it
        }

        return $c;
    }
}
