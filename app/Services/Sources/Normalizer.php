<?php

namespace App\Services\Sources;

use Illuminate\Support\Str;

class Normalizer
{
    public static function title(string $t): string
    {
        $t = Str::lower(html_entity_decode(strip_tags($t)));
        $t = preg_replace('/\((m|f|w|d|x|\/|\s)+\)/u', ' ', $t);
        $t = preg_replace('/[^\p{L}\p{N}\+#\.]+/u', ' ', $t);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    public static function company(string $c): string
    {
        $c = Str::lower($c);
        $c = preg_replace('/\b(inc|llc|ltd|gmbh|corp|co|limited|plc|ag|sa)\b\.?/u', ' ', $c);

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $c));
    }

    public static function fingerprint(string $title, string $company, ?string $location): string
    {
        return hash('sha256', self::title($title).'|'.self::company($company).'|'.self::locationKey($location));
    }

    /** Remote feeds say "Worldwide", "Anywhere" or nothing for the same thing. */
    public static function locationKey(?string $location): string
    {
        $loc = Str::lower(trim((string) $location));

        return in_array($loc, ['', 'worldwide', 'anywhere', 'global', 'remote', 'anywhere in the world', 'worldwide (remote)', 'remote worldwide', 'earth'], true) ? 'worldwide' : $loc;
    }

    /** Fingerprints a job could have been stored under: today's, the one before location buckets, and the one for a blank location. */
    public static function fingerprintCandidates(string $title, string $company, ?string $location): array
    {
        $base = self::title($title).'|'.self::company($company).'|';
        $c = [self::fingerprint($title, $company, $location), hash('sha256', $base.Str::lower(trim((string) $location)))];
        if (self::locationKey($location) === 'worldwide') { $c[] = hash('sha256', $base); }

        return array_values(array_unique($c));
    }

    /** Same page, different tracking: lower-case host without www, no fragment, no utm/ref/source query, no trailing slash. */
    public static function canonicalUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! ($p = parse_url($url)) || empty($p['host'])) { return null; }
        parse_str($p['query'] ?? '', $q);
        $q = array_filter($q, fn ($k) => ! preg_match('/^(utm_|ref$|source$|src$|gclid$|fbclid$)/i', (string) $k), ARRAY_FILTER_USE_KEY);
        ksort($q);
        $path = rtrim($p['path'] ?? '', '/');

        return mb_substr(Str::lower(preg_replace('/^www\./', '', $p['host'])).$path.($q ? '?'.http_build_query($q) : ''), 0, 500);
    }

    /** Parse "$40,000 - $50,000" style text into [min, max]; null when not clearly numeric. */
    public static function salary(?string $text): array
    {
        if (! $text || ! preg_match_all('/(\d[\d,\.]*)\s*([kK])?/', $text, $m, PREG_SET_ORDER)) {
            return [null, null];
        }
        $vals = [];
        foreach ($m as $x) {
            $n = (float) str_replace(',', '', $x[1]);
            if (! empty($x[2])) { $n *= 1000; }
            if ($n >= 1000) { $vals[] = (int) $n; }
        }

        return $vals ? [min($vals), max($vals)] : [null, null];
    }

    public static function employmentType(?string $t): ?string
    {
        $t = Str::lower((string) $t);

        return match (true) {
            str_contains($t, 'full') || str_contains($t, 'vollzeit') => 'full_time',
            str_contains($t, 'part') || str_contains($t, 'teilzeit') => 'part_time',
            str_contains($t, 'contract') || str_contains($t, 'befristet') && ! str_contains($t, 'unbefristet') => 'contract',
            str_contains($t, 'freelance') || str_contains($t, 'freiberuf') => 'freelance',
            str_contains($t, 'intern') || str_contains($t, 'praktik') => 'internship',
            default => null,
        };
    }
}
