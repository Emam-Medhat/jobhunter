<?php

namespace App\Services\Matching;

use App\Models\Job;

/**
 * Deterministic scoring, no AI: each criterion yields 0..100 or null (not applicable: missing data on either side).
 * The final score is the weighted mean of the applicable criteria only, so missing data never counts as a mismatch.
 */
class MatchEngine
{
    public static function score(Candidate $c, Job $job, array $w): array
    {
        $text = ($job->title.' '.($job->description ?? ''));
        $jobSkills = Text::skills($text);
        $have = array_intersect_key($jobSkills, $c->skills);
        $matching = array_keys($have);
        $missing = array_values(array_diff(array_keys($jobSkills), $matching));
        $comp = [];

        $comp['skills'] = $jobSkills ? (int) round(100 * count($matching) / count($jobSkills)) : null;

        $req = Text::requiredYears($text);
        $comp['experience'] = ($req !== null && $c->years !== null) ? (int) round(100 * min(1, $c->years / $req)) : null;

        $jt = Text::tokens($job->title); $best = 0.0;
        foreach ($c->titles as $t) {
            $ct = Text::tokens($t);
            if ($ct && $jt) { $best = max($best, count(array_intersect($jt, $ct)) / min(count($jt), count($ct))); }
        }
        $comp['title'] = ($c->titles && $jt) ? (int) round(100 * $best) : null;

        $js = Text::seniority($job->title);
        $comp['seniority'] = ($js !== null && $c->seniority !== null) ? [100, 60, 20, 0, 0, 0][min(5, abs($js - $c->seniority))] : null;

        $comp['location'] = self::location($c, $job);

        $comp['employment_type'] = ($c->employmentTypes && $job->employment_type) ? (in_array($job->employment_type, $c->employmentTypes, true) ? 100 : 30) : null;

        $comp['salary'] = null;
        if ($c->expectedSalary && $job->salary_max && $job->salary_currency && $c->currency && strcasecmp($job->salary_currency, $c->currency) === 0) {
            $comp['salary'] = $job->salary_max >= $c->expectedSalary ? 100 : (int) round(100 * $job->salary_max / $c->expectedSalary);
        }

        $sum = 0.0; $den = 0.0;
        foreach ($comp as $k => $v) {
            if ($v !== null && ($w[$k] ?? 0) > 0) { $sum += $w[$k] * $v; $den += $w[$k]; }
        }
        $score = $den > 0 ? (int) round($sum / $den) : 0;

        $out = ['score' => $score, 'components' => collect($comp)->map(fn ($v, $k) => ['score' => $v, 'weight' => $w[$k] ?? 0])->all(),
            'matching_skills' => array_slice($matching, 0, 40), 'missing_skills' => array_slice($missing, 0, 40)];
        [$out['strengths'], $out['weaknesses']] = self::notes($comp, $matching, $missing, $c, $job, $req);
        $out['explanation'] = self::explain($score, $comp, $matching, $missing, $den);

        return $out;
    }

    private static function location(Candidate $c, Job $job): ?int
    {
        $remote = $job->workplace_type === 'remote';
        if ($job->country && $c->country && strcasecmp($job->country, $c->country) === 0) { return 100; }
        if ($job->country && in_array($job->country, $c->countries, true)) { return 90; }
        if ($remote) { return $job->country ? ($c->relocation === 'yes' ? 60 : 40) : 60; }   // remote with no stated country: eligibility unknown, not assumed
        if ($job->country && ($c->country || $c->countries)) { return $c->relocation === 'yes' ? 50 : ($c->relocation === 'maybe' ? 30 : 5); }

        return null;
    }

    private static function notes(array $comp, array $matching, array $missing, Candidate $c, Job $job, ?int $req): array
    {
        $s = []; $wk = [];
        if ($matching) { $s[] = 'Matches '.count($matching).' skill'.(count($matching) === 1 ? '' : 's').' the job mentions: '.implode(', ', array_slice($matching, 0, 6)).'.'; }
        if (($comp['title'] ?? 0) >= 60) { $s[] = 'Your past titles are close to this job title.'; }
        if (($comp['seniority'] ?? 0) === 100) { $s[] = 'The seniority level fits.'; }
        if (($comp['location'] ?? 0) >= 90) { $s[] = 'The location fits.'; }
        if (($comp['experience'] ?? 0) === 100 && $req) { $s[] = "Your experience ({$c->years} years) meets the {$req} years asked."; }
        if (($comp['salary'] ?? 0) === 100) { $s[] = 'The stated salary reaches your expectation.'; }
        if ($missing) { $wk[] = 'The job mentions skills not found in your CV: '.implode(', ', array_slice($missing, 0, 6)).'.'; }
        if (isset($comp['experience']) && $comp['experience'] < 100) { $wk[] = "The job asks for about {$req} years; your CV shows {$c->years}."; }
        if (isset($comp['seniority']) && $comp['seniority'] < 60) { $wk[] = 'The job seniority differs from your level.'; }
        if (isset($comp['location']) && $comp['location'] < 50) { $wk[] = $job->workplace_type === 'remote' ? 'Remote, but eligibility for your country is not stated.' : 'The job is in another country than yours.'; }
        if (isset($comp['salary']) && $comp['salary'] < 100) { $wk[] = 'The stated salary is below your expectation.'; }
        if (isset($comp['employment_type']) && $comp['employment_type'] < 100) { $wk[] = 'The employment type is not one you prefer.'; }

        return [$s, $wk];
    }

    private static function explain(int $score, array $comp, array $matching, array $missing, float $den): string
    {
        $parts = [];
        foreach (Weights::LABELS as $k => $label) {
            $parts[] = __($label).': '.($comp[$k] === null ? __('not enough data') : $comp[$k].'%');
        }
        $skillsLine = $comp['skills'] === null ? __('The posting names no skills we recognise, so skills did not affect the score.') : count($matching).' '.__('of').' '.(count($matching) + count($missing)).' '.__('skills the job mentions are in your profile.');

        return __('Score :score/100 is the weighted average of the criteria that have data on both sides (criteria without data are left out, not counted against you).', ['score' => $score]).' '.$skillsLine.' '.implode('; ', $parts).'.';
    }
}
