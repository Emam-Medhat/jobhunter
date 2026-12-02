<?php

namespace App\Services\Jobs;

use App\Models\Job;

/** Computes the derived columns (remote eligibility, quality, normalised salary). Derived data only: source fields are never changed. */
class JobIntelligence
{
    public const INPUTS = ['location', 'description', 'workplace_type', 'country', 'employment_type', 'published_at', 'application_url', 'salary_min', 'salary_max', 'salary_currency'];

    public static function attributes(Job $j): array
    {
        [$elig, $reason] = RemoteEligibility::value($j->workplace_type, $j->location, $j->description);
        [$q, $details] = JobQuality::score($j);
        $s = SalaryNormalizer::normalize($j);
        $now = now();

        return [
            'remote_eligibility' => $elig, 'remote_eligibility_reason' => $reason, 'remote_eligibility_at' => $now,
            'quality_score' => $q, 'quality_details' => json_encode($details), 'quality_scored_at' => $now,
            'salary_period' => $s['period'], 'salary_period_basis' => $s['basis'], 'salary_min_usd_year' => $s['min'], 'salary_max_usd_year' => $s['max'], 'salary_normalized_at' => $now,
        ];
    }
}
