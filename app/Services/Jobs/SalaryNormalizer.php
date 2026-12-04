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
    /** @return array{period:?string,basis:?string,min:?int,max:?int,rate:?float,rate_source:?string,rate_date:?string,tmin:?int,tmax:?int,tcur:?string} */
    public static function normalize(Job $j): array
    {
        $none = ['period' => null, 'basis' => null, 'min' => null, 'max' => null, 'rate' => null, 'rate_source' => null, 'rate_date' => null, 'tmin' => null, 'tmax' => null, 'tcur' => null];
        if ($j->salary_max) {
            // The source gave numbers. The period must be stated next to the same amounts or in a salary sentence; never inferred from a stray word.
            $period = SalaryParser::periodForFields($j->description, $j->salary_min, $j->salary_max, $j->salary_currency, $j->country);
            $basis = 'stated';
            if (! $period && self::sourceStatesAnnual($j)) { $period = 'year'; $basis = 'source'; }
            if (! $period) { return $none; }
            $cur = strtoupper((string) $j->salary_currency); $min = $j->salary_min; $max = $j->salary_max;
        } else {
            $t = SalaryParser::fromText($j->description, $j->salary_currency, $j->country);
            if (! $t) { return $none; }
            $period = $t['period']; $cur = $t['currency']; $min = $t['min']; $max = $t['max']; $basis = 'text';
            $none['tmin'] = $min; $none['tmax'] = $max; $none['tcur'] = $cur;
        }
        $out = ['period' => $period, 'basis' => $basis] + $none;
        $rate = config('fx.to_usd')[$cur] ?? null;
        if (! $rate) { return $out; }
        $mult = SalaryParser::PERIODS[$period];
        $conv = fn ($v) => $v === null ? null : (int) round($v * $mult * $rate);

        return array_merge($out, ['min' => $conv($min), 'max' => $conv($max), 'rate' => (float) $rate, 'rate_source' => config('fx.source'), 'rate_date' => config('fx.as_of')]);
    }

    /**
     * Sources whose adapter stores a salary ONLY when the source itself says the pay period is annual (documented in the source's API reference).
     * A job counts only when every source record behind it comes from such a source.
     */
    public static function sourceStatesAnnual(Job $j): bool
    {
        if (! $j->exists) { return false; }
        $keys = \Illuminate\Support\Facades\DB::table('source_job_records')->join('sources', 'sources.id', '=', 'source_job_records.source_id')
            ->where('source_job_records.job_id', $j->id)->pluck('sources.key')->unique()->all();

        return $keys !== [] && array_diff($keys, config('fx.annual_only_sources', [])) === [];
    }
}
