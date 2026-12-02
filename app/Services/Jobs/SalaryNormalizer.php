<?php

namespace App\Services\Jobs;

use App\Models\Job;

/** Turns a stated salary range into a yearly USD ESTIMATE using the fixed table in config/fx.php. Never invents a salary. */
class SalaryNormalizer
{
    /** @return array{period:?string,basis:?string,min:?int,max:?int} */
    public static function normalize(Job $j): array
    {
        $none = ['period' => null, 'basis' => null, 'min' => null, 'max' => null];
        if (! $j->salary_max) { return $none; }
        $text = mb_strtolower(strip_tags((string) $j->description));
        $period = null; $basis = null;
        if (preg_match('/(per|an|\/|a)\s*hour|hourly|\/\s*hr\b/u', $text)) { $period = 'hour'; $basis = 'stated'; }
        elseif (preg_match('/per\s+month|monthly|\/\s*mo(nth)?\b/u', $text)) { $period = 'month'; $basis = 'stated'; }
        elseif (preg_match('/per\s+(year|annum)|annual(ly)?|yearly|\/\s*(yr|year)\b|p\.a\./u', $text)) { $period = 'year'; $basis = 'stated'; }
        elseif ($j->salary_max >= 10000) { $period = 'year'; $basis = 'assumed'; }
        if (! $period) { return $none; }
        $rate = config('fx.to_usd')[strtoupper((string) $j->salary_currency)] ?? null;
        if (! $rate) { return ['period' => $period, 'basis' => $basis, 'min' => null, 'max' => null]; }
        $mult = ['hour' => 2080, 'month' => 12, 'year' => 1][$period];
        $conv = fn ($v) => $v === null ? null : (int) round($v * $mult * $rate);

        return ['period' => $period, 'basis' => $basis, 'min' => $conv($j->salary_min), 'max' => $conv($j->salary_max)];
    }
}
