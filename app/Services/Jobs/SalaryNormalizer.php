<?php

namespace App\Services\Jobs;

use App\Models\Job;

/**
 * Turns a stated salary range into a yearly USD ESTIMATE. The original currency, minimum and maximum stay in salary_currency/min/max.
 * The period is used only when the posting text states it. No period stated means no conversion (a large number is not proof of a yearly salary).
 * The rate comes from the static table in config/fx.php; the rate, its source label and its date are stored with the estimate.
 */
class SalaryNormalizer
{
    /** @return array{period:?string,basis:?string,min:?int,max:?int,rate:?float,rate_source:?string,rate_date:?string} */
    public static function normalize(Job $j): array
    {
        $none = ['period' => null, 'basis' => null, 'min' => null, 'max' => null, 'rate' => null, 'rate_source' => null, 'rate_date' => null];
        if (! $j->salary_max) { return $none; }
        $text = mb_strtolower(strip_tags((string) $j->description));
        $period = null;
        if (preg_match('/(per|an|\/|a)\s*hour|hourly|\/\s*hr\b/u', $text)) { $period = 'hour'; }
        elseif (preg_match('/per\s+month|monthly|\/\s*mo(nth)?\b/u', $text)) { $period = 'month'; }
        elseif (preg_match('/per\s+(year|annum)|annual(ly)?|yearly|\/\s*(yr|year)\b|p\.a\./u', $text)) { $period = 'year'; }
        if (! $period) { return $none; }
        $out = ['period' => $period, 'basis' => 'stated'] + $none;
        $rate = config('fx.to_usd')[strtoupper((string) $j->salary_currency)] ?? null;
        if (! $rate) { return $out; }
        $mult = ['hour' => 2080, 'month' => 12, 'year' => 1][$period];
        $conv = fn ($v) => $v === null ? null : (int) round($v * $mult * $rate);

        return array_merge($out, ['min' => $conv($j->salary_min), 'max' => $conv($j->salary_max), 'rate' => (float) $rate, 'rate_source' => config('fx.source'), 'rate_date' => config('fx.as_of')]);
    }
}
