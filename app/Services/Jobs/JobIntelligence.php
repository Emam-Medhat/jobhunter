<?php

namespace App\Services\Jobs;

use App\Models\Job;

/** Computes the derived columns (remote eligibility, quality, normalised salary). Derived data only: source fields are never changed. */
class JobIntelligence
{
    public const INPUTS = ['location', 'description', 'workplace_type', 'country', 'employment_type', 'published_at', 'application_url', 'salary_min', 'salary_max', 'salary_currency', 'last_seen_at'];

    public static function attributes(Job $j): array
    {
        [$elig, $reason] = RemoteEligibility::value($j->workplace_type, $j->location, $j->description);
        $evidence = RemoteEligibility::$evidence;
        $s = SalaryNormalizer::normalize($j);
        [$c, $cDetails] = JobCompleteness::score($j);
        // quality_score reads salary_period, so give it the period just computed.
        $j->salary_period = $s['period'];
        [$q, $details] = JobQuality::score($j);
        $now = now();

        return [
            'remote_eligibility' => $elig, 'remote_eligibility_reason' => $reason, 'remote_eligibility_at' => $now, 'remote_eligibility_evidence' => $evidence ? mb_substr($evidence, 0, 300) : null,
            'completeness_score' => $c, 'completeness_details' => json_encode($cDetails),
            'quality_score' => $q, 'quality_details' => json_encode($details), 'quality_scored_at' => $now,
            'salary_period' => $s['period'], 'salary_period_basis' => $s['basis'], 'salary_fx_rate' => $s['rate'], 'salary_fx_source' => $s['rate_source'], 'salary_fx_date' => $s['rate_date'], 'salary_min_usd_year' => $s['min'], 'salary_max_usd_year' => $s['max'], 'salary_text_min' => $s['tmin'], 'salary_text_max' => $s['tmax'], 'salary_text_currency' => $s['tcur'], 'salary_normalized_at' => $now,
        ];
    }
}
