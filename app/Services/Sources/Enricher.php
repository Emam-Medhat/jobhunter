<?php

namespace App\Services\Sources;

use Illuminate\Support\Str;

/**
 * Derives country, city and experience level from the text a source gave us.
 * These are inferences, shown as such in the UI. A source-provided country always wins.
 */
class Enricher
{
    private const COUNTRIES = [
        'Egypt' => ['egypt', 'eg', 'cairo', 'giza', 'alexandria', 'mansoura'],
        'United Arab Emirates' => ['uae', 'united arab emirates', 'dubai', 'abu dhabi', 'sharjah'],
        'Saudi Arabia' => ['saudi arabia', 'ksa', 'riyadh', 'jeddah', 'dammam'],
        'Qatar' => ['qatar', 'doha'], 'Kuwait' => ['kuwait'], 'Bahrain' => ['bahrain'], 'Oman' => ['oman', 'muscat'],
        'Jordan' => ['jordan', 'amman'], 'Morocco' => ['morocco', 'casablanca'], 'Turkey' => ['turkey', 'turkiye', 'istanbul'],
        'United States' => ['united states', 'usa', 'us', 'u.s.', 'new york', 'san francisco', 'washington', 'california', 'texas'],
        'Canada' => ['canada', 'toronto', 'vancouver', 'montreal'],
        'United Kingdom' => ['united kingdom', 'uk', 'london', 'england', 'manchester'],
        'Germany' => ['germany', 'berlin', 'munich'], 'France' => ['france', 'paris'], 'Spain' => ['spain', 'madrid', 'barcelona'],
        'Portugal' => ['portugal', 'lisbon'], 'Poland' => ['poland', 'warsaw', 'krakow'], 'Netherlands' => ['netherlands', 'amsterdam'],
        'Ireland' => ['ireland', 'dublin'], 'Italy' => ['italy', 'milan', 'rome'], 'Serbia' => ['serbia', 'belgrade'],
        'India' => ['india', 'bangalore', 'mumbai'], 'Australia' => ['australia', 'sydney', 'melbourne'],
        'Singapore' => ['singapore'], 'Brazil' => ['brazil'], 'Mexico' => ['mexico'], 'Argentina' => ['argentina'],
    ];

    private const ISO = [
        'AE' => 'United Arab Emirates',
        'EG' => 'Egypt',
        'SA' => 'Saudi Arabia',
        'QA' => 'Qatar',
        'KW' => 'Kuwait',
        'BH' => 'Bahrain',
        'OM' => 'Oman',
        'JO' => 'Jordan',
        'LB' => 'Lebanon',
        'MA' => 'Morocco',
        'TN' => 'Tunisia',
        'DZ' => 'Algeria',
        'SN' => 'Senegal',
        'CI' => 'Ivory Coast',
        'NG' => 'Nigeria',
        'KE' => 'Kenya',
        'ZA' => 'South Africa',
        'GH' => 'Ghana',
        'TR' => 'Turkey',
        'US' => 'United States',
        'CA' => 'Canada',
        'GB' => 'United Kingdom',
        'UK' => 'United Kingdom',
        'DE' => 'Germany',
        'FR' => 'France',
        'ES' => 'Spain',
        'PT' => 'Portugal',
        'PL' => 'Poland',
        'NL' => 'Netherlands',
        'IE' => 'Ireland',
        'IT' => 'Italy',
        'RS' => 'Serbia',
        'CH' => 'Switzerland',
        'SE' => 'Sweden',
        'NO' => 'Norway',
        'DK' => 'Denmark',
        'FI' => 'Finland',
        'AT' => 'Austria',
        'BE' => 'Belgium',
        'CZ' => 'Czechia',
        'RO' => 'Romania',
        'BG' => 'Bulgaria',
        'GR' => 'Greece',
        'UA' => 'Ukraine',
        'CY' => 'Cyprus',
        'LT' => 'Lithuania',
        'LV' => 'Latvia',
        'EE' => 'Estonia',
        'IN' => 'India',
        'PK' => 'Pakistan',
        'BD' => 'Bangladesh',
        'SG' => 'Singapore',
        'MY' => 'Malaysia',
        'ID' => 'Indonesia',
        'PH' => 'Philippines',
        'VN' => 'Vietnam',
        'TH' => 'Thailand',
        'JP' => 'Japan',
        'KR' => 'South Korea',
        'CN' => 'China',
        'HK' => 'Hong Kong',
        'TW' => 'Taiwan',
        'AU' => 'Australia',
        'NZ' => 'New Zealand',
        'BR' => 'Brazil',
        'MX' => 'Mexico',
        'AR' => 'Argentina',
        'CL' => 'Chile',
        'CO' => 'Colombia',
        'PE' => 'Peru',
        'IL' => 'Israel',
        'IQ' => 'Iraq',
        'PS' => 'Palestine', 'AZ' => 'Azerbaijan', 'RU' => 'Russia', 'BY' => 'Belarus', 'GE' => 'Georgia', 'KG' => 'Kyrgyzstan', 'KZ' => 'Kazakhstan', 'MN' => 'Mongolia', 'UY' => 'Uruguay', 'UZ' => 'Uzbekistan',
    ];

    /** @return array{country: ?string, city: ?string} */
    public static function place(?string $location): array
    {
        $loc = trim((string) $location);
        if ($loc === '' || preg_match('/^(worldwide|anywhere|global|remote|europe|emea|apac|latam|americas?)$/i', $loc)) {
            return ['country' => null, 'city' => null];
        }
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,\/;|]+|\s[-\x{2013}\x{2014}]\s/u', $loc))));
        $country = null;
        foreach (array_reverse($parts) as $p) {
            $country = self::countryOf($p);
            if ($country) { break; }
        }
        $city = null;
        if ($parts && ! self::countryOf($parts[0]) || (count($parts) > 1 && self::countryOf($parts[0]) && self::isCity($parts[0]))) {
            $c = $parts[0];
            $city = mb_strlen($c) <= 80 && ! preg_match('/remote|worldwide|anywhere|hybrid|onsite/i', $c) ? $c : null;
        }
        if (! $country && ! $city) { return ['country' => null, 'city' => null]; }
        // A bare place name with no country match is only a city when it is short and looks like one.
        if (! $country && count($parts) === 1 && Str::wordCount($city ?? '') > 3) { $city = null; }

        return ['country' => $country, 'city' => $city];
    }

    /** Source-provided countries are often ISO codes ("SN"); store full English names so filters stay consistent. */
    public static function normalizeCountry(?string $c): ?string
    {
        $c = trim((string) $c);
        if ($c === '') { return null; }
        if (preg_match('/^[A-Za-z]{2}$/', $c)) {
            if (isset(self::ISO[strtoupper($c)])) { return self::ISO[strtoupper($c)]; }
            if (class_exists(\Locale::class)) {
                $n = \Locale::getDisplayRegion('-'.strtoupper($c), 'en');
                if ($n && $n !== strtoupper($c) && ! str_starts_with($n, 'Unknown')) { return $n; }
            }
        }

        return mb_substr($c, 0, 100);
    }

    private static function countryOf(string $p): ?string
    {
        $p = Str::lower(trim($p, " .()"));
        // "Saudi Arabia (Remote)", "Remote Saudi Arabia", "Dubai - Hybrid": drop work-mode words, keep the place.
        $stripped = trim((string) preg_replace('/\b(remote|hybrid|on-?site|office|based)\b/i', ' ', $p), " .()-");
        if ($stripped !== '' && $stripped !== $p) { $p = preg_replace('/\s+/', ' ', $stripped); }
        foreach (self::COUNTRIES as $name => $aliases) {
            if (Str::lower($name) === $p || in_array($p, $aliases, true)) { return $name; }
        }

        return null;
    }

    private static function isCity(string $p): bool
    {
        return Str::lower($p) !== Str::lower((string) self::countryOf($p));
    }

    public static function experience(string $title): ?string
    {
        $t = ' '.Str::lower($title).' ';

        return match (true) {
            (bool) preg_match('/\b(intern|internship|trainee|apprentice)\b/', $t) => 'internship',
            (bool) preg_match('/\b(junior|jr|entry[- ]level|graduate|associate)\b/', $t) => 'junior',
            (bool) preg_match('/\b(principal|staff|head of|director|vp|chief|architect)\b/', $t) => 'lead',
            (bool) preg_match('/\b(lead|manager)\b/', $t) => 'lead',
            (bool) preg_match('/\b(senior|sr)\b/', $t) => 'senior',
            (bool) preg_match('/\b(mid|middle|intermediate)\b/', $t) => 'mid',
            default => null,
        };
    }
}
