<?php

namespace App\Services\Ai\Features;

use App\Models\Job;
use App\Services\Matching\Text;

/** The part of the skills gap that needs no AI: skills the job text names (from our known skill list) that the CV does not show. */
class SkillsGapLocal
{
    public static function run(array $cv, Job $job): array
    {
        $need = Text::skills($job->title.' '.(string) $job->description);
        $have = Text::skills(json_encode($cv, JSON_UNESCAPED_UNICODE) ?: '');
        $haveKeys = array_map('mb_strtolower', array_keys($have));
        $matched = $missing = [];
        foreach ($need as $s => $type) { if (in_array(mb_strtolower($s), $haveKeys, true)) { $matched[] = $s; } else { $missing[] = $s; } }

        return ['matched' => $matched, 'missing' => $missing, 'known_skills_only' => true];
    }
}
