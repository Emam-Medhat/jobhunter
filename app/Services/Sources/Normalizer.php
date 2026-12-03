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
        $loc = Str::lower(trim((string) $location));

        return hash('sha256', self::title($title).'|'.self::company($company).'|'.$loc);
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
            str_contains($t, 'full') => 'full_time',
            str_contains($t, 'part') => 'part_time',
            str_contains($t, 'contract') => 'contract',
            str_contains($t, 'freelance') => 'freelance',
            str_contains($t, 'intern') => 'internship',
            default => null,
        };
    }
}
