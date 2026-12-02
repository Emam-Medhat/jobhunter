<?php

namespace App\Services\Jobs;

use App\Models\Job;

/** completeness_score, 0-100: how many of the expected fields the posting fills in. It says how much usable information the posting carries, not whether the job is good or real. */
class JobCompleteness
{
    public const WEIGHTS = ['description' => 35, 'salary' => 15, 'location' => 10, 'country' => 10, 'employment_type' => 10, 'workplace_type' => 5, 'published_at' => 10, 'apply_url' => 5];

    /** @return array{0:int,1:array<string,int>} */
    public static function score(Job $j): array
    {
        $len = mb_strlen(trim(strip_tags((string) $j->description)));
        $d = [
            'description' => $len >= 400 ? 35 : ($len >= 150 ? 20 : ($len >= 40 ? 8 : 0)),
            'salary' => $j->salary_max ? 15 : 0,
            'location' => filled($j->location) ? 10 : 0,
            'country' => filled($j->country) ? 10 : 0,
            'employment_type' => filled($j->employment_type) ? 10 : 0,
            'workplace_type' => filled($j->workplace_type) ? 5 : 0,
            'published_at' => $j->published_at ? 10 : 0,
            'apply_url' => str_starts_with((string) $j->application_url, 'https://') ? 5 : 0,
        ];

        return [array_sum($d), $d];
    }
}
