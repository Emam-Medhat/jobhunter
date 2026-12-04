<?php

namespace App\Services\Jobs;

/**
 * Reads salary figures out of posting text. It only reports a figure when the amount, the currency AND the period are explicit
 * (or the amounts match the source's own fields). Anything ambiguous returns nothing: "negotiable", a bare $ with no country
 * evidence, two different salary figures, bonuses, funding rounds, a number with no period.
 */
class SalaryParser
{
    public const PERIODS = ['year' => 1, 'month' => 12, 'week' => 52, 'day' => 260, 'hour' => 2080];   // hour/day/week use a standard 40h x 52w year
    private const BOUNDS = ['year' => [2000, 5000000], 'month' => [100, 500000], 'week' => [20, 100000], 'day' => [5, 20000], 'hour' => [2, 2000]];
    private const DOLLAR = ['USD', 'CAD', 'AUD', 'NZD', 'SGD', 'HKD'];
    private const CODES = 'USD|EUR|GBP|EGP|AED|SAR|QAR|KWD|BHD|OMR|CAD|AUD|NZD|INR|CHF|PLN|RON|PKR|TRY|ZAR|NGN|KES|MAD';
    private const REJECT = '/bonus|stipend|funding|raised|revenue|valuation|budget|equity|sign-?on|referral|allowance|reimburs|relocation|commission|\bote\b|per diem|series [a-e]\b|million|billion|investors?|arr\b|grant|prize|insurance|401|donat|tuition|fine\b|penalt/i';

    public static function clean(?string $html): string
    {
        $t = html_entity_decode(strip_tags(preg_replace('/<(br|p|li|div|h\d|tr)[^>]*>/i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5);
        $t = str_replace(["\u{00A0}", "\u{202F}", "\u{2013}", "\u{2014}", "\u{2212}"], [' ', ' ', '-', '-', '-'], $t);

        return mb_substr($t, 0, 20000);
    }

    /** "120,000" "120.000" "85k" "1.5k" "95.5" -> float, or null. */
    public static function number(string $s): ?float
    {
        $s = strtolower(trim($s)); $k = false;
        if (str_ends_with($s, 'k')) { $k = true; $s = rtrim($s, 'k '); }
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) { $s = str_replace(',', '', $s); }
        elseif (! $k && preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) { $s = str_replace('.', '', $s); }
        elseif (str_contains($s, ',')) { return null; }
        if (! is_numeric($s)) { return null; }

        return (float) $s * ($k ? 1000 : 1);
    }

    private static function currency(string $marker, ?string $fieldCurrency, ?string $country): ?string
    {
        $m = strtoupper(trim($marker));
        $map = ['US$' => 'USD', 'US $' => 'USD', '€' => 'EUR', '£' => 'GBP', 'E£' => 'EGP', 'LE' => 'EGP', 'CA$' => 'CAD', 'C$' => 'CAD', 'A$' => 'AUD', 'AU$' => 'AUD', '₹' => 'INR'];
        if (isset($map[$m])) { return $map[$m]; }
        if (preg_match('/^('.self::CODES.')$/', $m)) { return $m; }
        if ($m === '$') {   // a bare dollar sign names no country: only trusted with other evidence
            if ($fieldCurrency && in_array(strtoupper($fieldCurrency), self::DOLLAR, true)) { return strtoupper($fieldCurrency); }

            return $country === 'United States' ? 'USD' : null;
        }

        return null;
    }

    private static function periodWord(string $w): ?string
    {
        $w = strtolower($w);

        return match (true) {
            in_array($w, ['year', 'annum', 'yr', 'annually', 'yearly', 'annual', 'p.a.'], true) => 'year',
            in_array($w, ['month', 'mo', 'monthly'], true) => 'month',
            in_array($w, ['hour', 'hr', 'hourly'], true) => 'hour',
            in_array($w, ['day', 'daily'], true) => 'day',
            in_array($w, ['week', 'wk', 'weekly'], true) => 'week',
            default => null,
        };
    }

    /** @return array<int,array{min:?float,max:?float,currency:?string,period:?string,salary_context:bool}> */
    public static function mentions(string $text, ?string $fieldCurrency = null, ?string $country = null): array
    {
        $cur = 'US\$|US \$|CA\$|C\$|AU\$|A\$|E£|\$|€|£|₹|'.self::CODES;
        $amt = '\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d{1,3}(?:\.\d{3})+(?![\d])|\d+(?:\.\d+)?\s?[kK](?![a-zA-Z])|\d+(?:\.\d+)?';
        $re = '/(?<lead>\b(?:up to|from|starting at|starts at|minimum of|min\.?|between)\s+)?(?<c1>'.$cur.')\s?(?<a1>'.$amt.')(?:\s?(?:\/|per\s)\s?(?:hr|hour|year|yr|month|mo|day|week)(?=\s?(?:-|to|and)\s?(?:'.$cur.')?\s?\d))?(?:\s?(?:-|to|and)\s?(?<c2>'.$cur.')?\s?(?<a2>'.$amt.'))?(?:\s?(?<c3>'.self::CODES.')\b)?/iu';
        $out = [];
        if (! preg_match_all($re, $text, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return []; }
        foreach ($ms as $m) {
            $start = $m[0][1]; $full = $m[0][0]; $end = $start + strlen($full);
            $before = substr($text, max(0, $start - 60), min(60, $start)); $after = substr($text, $end, 60);
            // Suffix m/b right after the number (5M, 1.2B) is money of another kind. A digit run directly before is part of a bigger number.
            if (preg_match('/^\s?(m|b|mm|bn|million|billion)\b/i', $after)) { continue; }
            if (preg_match('/\d$/', $before)) { continue; }
            $ctxNear = substr($before, -40).' '.substr($after, 0, 40);
            if (preg_match(self::REJECT, $ctxNear)) { continue; }
            $c = self::currency($m['c1'][0], $fieldCurrency, $country) ?? null;
            if (! empty($m['c3'][0])) { $c = strtoupper($m['c3'][0]); }
            $a1 = self::number($m['a1'][0]); $a2 = isset($m['a2'][0]) && $m['a2'][0] !== '' ? self::number($m['a2'][0]) : null;
            if ($a1 === null) { continue; }
            // "50-60k": the k belongs to both ends.
            if ($a2 !== null && preg_match('/[kK]$/', $m['a2'][0]) && ! preg_match('/[kK]$/', $m['a1'][0]) && $a1 < 1000) { $a1 *= 1000; }
            $lead = strtolower(trim($m['lead'][0] ?? ''));
            if ($a2 !== null) { [$min, $max] = [min($a1, $a2), max($a1, $a2)]; }
            elseif (in_array($lead, ['up to'], true)) { [$min, $max] = [null, $a1]; }
            elseif (in_array($lead, ['from', 'starting at', 'starts at', 'minimum of', 'min', 'min.'], true)) { [$min, $max] = [$a1, null]; }
            else { [$min, $max] = [$a1, $a1]; }
            $period = null;
            if (preg_match('/^[\s,)\]*]*(?:(?:'.self::CODES.')\b\s*)?(?:\((?:gross|net|base|before tax)\)\s*)?(?:(?:per|a|an|each|every|\/|\bp\.)\s*(year|annum|yr|month|mo|hour|hr|day|week|wk)\b|(annually|yearly|monthly|hourly|daily|weekly)\b|p\.a\.)/i', $after, $pm)) {
                $period = self::periodWord(($pm[1] ?? '') !== '' ? $pm[1] : ($pm[2] ?? 'p.a.'));
            }
            if (! $period && preg_match('/(annual|yearly|monthly|hourly|daily|weekly)\s+(salary|pay|compensation|wage|rate|base|range)[^.\n]{0,40}$/i', $before, $bm)) { $period = self::periodWord($bm[1]); }
            $out[] = ['min' => $min, 'max' => $max, 'currency' => $c, 'period' => $period, 'salary_context' => (bool) preg_match('/(salary|compensation|pay\b|base|range|wage|remuneration|earn)/i', $before)];
        }

        return $out;
    }

    /** A period stated in a salary sentence without a number next to it ("Salary per month", "Annual salary", "Paid yearly"). One distinct period or null. */
    public static function statedPeriod(string $text): ?string
    {
        $found = [];
        if (preg_match_all('/\b(?:salary|pay|paid|compensation|wage|rate|remuneration)\b[^.\n]{0,40}?(?:\b(?:per|a|an)\s+|\/\s?)(year|annum|month|hour|day|week)\b/i', $text, $m)) { foreach ($m[1] as $w) { $found[] = self::periodWord($w); } }
        if (preg_match_all('/\b(annual|yearly|monthly|hourly|daily|weekly)\s+(?:salary|pay|compensation|wage|rate|base)\b/i', $text, $m)) { foreach ($m[1] as $w) { $found[] = self::periodWord($w); } }
        if (preg_match_all('/\bpaid\s+(yearly|monthly|hourly|weekly|daily|annually)\b/i', $text, $m)) { foreach ($m[1] as $w) { $found[] = self::periodWord($w); } }
        $found = array_values(array_unique(array_filter($found)));

        return count($found) === 1 ? $found[0] : null;
    }

    private static function plausible(array $c): bool
    {
        if (! $c['currency'] || ! $c['period'] || ! isset(self::BOUNDS[$c['period']])) { return false; }
        [$lo, $hi] = self::BOUNDS[$c['period']];
        foreach (['min', 'max'] as $k) { if ($c[$k] !== null && ($c[$k] < $lo || $c[$k] > $hi)) { return false; } }
        if ($c['min'] !== null && $c['max'] !== null && $c['min'] > 0 && $c['max'] / $c['min'] > 6) { return false; }

        return true;
    }

    /**
     * Figures stated only in the text. One distinct figure, or one that sits in a salary sentence while the others do not.
     * @return array{min:?int,max:?int,currency:string,period:string}|null
     */
    public static function fromText(?string $html, ?string $fieldCurrency = null, ?string $country = null): ?array
    {
        $cands = array_values(array_filter(self::mentions(self::clean($html), $fieldCurrency, $country), fn ($c) => self::plausible($c)));
        if (! $cands) { return null; }
        $key = fn ($c) => json_encode([$c['min'], $c['max'], $c['currency'], $c['period']]);
        $distinct = collect($cands)->unique($key)->values();
        if ($distinct->count() > 1) {
            $ctx = $distinct->filter(fn ($c) => $c['salary_context'])->values();
            if ($ctx->count() !== 1) { return null; }   // two salary-looking figures: ambiguous, say nothing
            $distinct = $ctx;
        }
        $c = $distinct->first();

        return ['min' => $c['min'] === null ? null : (int) round($c['min']), 'max' => $c['max'] === null ? null : (int) round($c['max']), 'currency' => $c['currency'], 'period' => $c['period']];
    }

    /** Period for a salary the SOURCE gave as numbers: a text mention of the same amounts, else a period stated in a salary sentence. */
    public static function periodForFields(?string $html, ?int $min, ?int $max, ?string $currency, ?string $country = null): ?string
    {
        $text = self::clean($html);
        $periods = [];
        foreach (self::mentions($text, $currency, $country) as $m) {
            if (! $m['period']) { continue; }
            if (($m['currency'] && $currency && $m['currency'] !== strtoupper($currency))) { continue; }
            $hit = false;
            foreach ([$min, $max] as $f) { foreach ([$m['min'], $m['max']] as $v) { if ($f && $v && abs($v - $f) / $f <= 0.01) { $hit = true; } } }
            if ($hit) { $periods[] = $m['period']; }
        }
        $periods = array_values(array_unique($periods));
        if (count($periods) === 1) { return $periods[0]; }
        if (count($periods) > 1) { return null; }

        return self::statedPeriod($text);
    }
}
