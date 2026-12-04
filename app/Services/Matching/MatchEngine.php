<?php

namespace App\Services\Matching;

use App\Models\Job;

/**
 * Deterministic scoring, no AI: each criterion yields 0..100 or null (not applicable: missing data on either side).
 * The final score is the weighted mean of the applicable criteria only, so missing data never counts as a mismatch.
 */
class MatchEngine
{
    /** Bump when scoring rules change, so every stored score is recomputed. */
    public const VERSION = 7;
    public const MIN_SKILLS = 3;
    public const GATE_BELOW = 30;
    public const CAP_MISS = 39;
    public const CAP_UNKNOWN = 50;
    public const LEVELS = ['Intern', 'Junior', 'Mid-level', 'Senior', 'Lead', 'Director or above'];

    public static function status(?int $v): string
    {
        return $v === null ? 'unknown' : ($v >= 70 ? 'match' : ($v >= 30 ? 'partial' : 'miss'));
    }

    public static function score(Candidate $c, Job $job, array $w): array
    {
        $text = ($job->title.' '.($job->description ?? ''));
        $jobSkills = Text::skills($text);
        $have = array_intersect_key($jobSkills, $c->skills);
        $matching = array_keys($have);
        $missing = array_values(array_diff(array_keys($jobSkills), $matching));
        $comp = [];

        $d = [];
        // One named skill out of one is thin evidence, so the ratio is taken over at least MIN_SKILLS.
        $comp['skills'] = $jobSkills ? (int) round(100 * count($matching) / max(count($jobSkills), self::MIN_SKILLS)) : null;
        $d['skills'] = $comp['skills'] === null ? ['skills_none_named'] : [count($jobSkills) < self::MIN_SKILLS ? 'skills_cmp_few' : 'skills_cmp', ['have' => count($matching), 'total' => count($jobSkills), 'min' => self::MIN_SKILLS]];

        $req = Text::requiredYears($text);
        $comp['experience'] = ($req !== null && $c->years !== null) ? (int) round(100 * min(1, $c->years / $req)) : null;
        $d['experience'] = $comp['experience'] === null ? [$req === null ? 'experience_job_unknown' : 'experience_cand_unknown'] : ['experience_cmp', ['req' => $req, 'you' => $c->years]];

        // Title: the target titles the candidate typed win; past CV titles are the fallback. Synonyms collapse to shared tags.
        $basisTitles = $c->targetTitles ?: $c->titles; $jt = Text::roleTokens($job->title); $best = 0.0; $bestTitle = null;
        foreach ($basisTitles as $t) {
            $ct = Text::roleTokens($t);
            if ($ct && $jt) { $r = count(array_intersect($jt, $ct)) / min(count($jt), count($ct)); if ($r > $best) { $best = $r; $bestTitle = $t; } }
        }
        $comp['title'] = ($basisTitles && $jt) ? (int) round(100 * $best) : null;
        $d['title'] = $comp['title'] === null ? ['title_unknown'] : ($c->targetTitles ? ['title_target', ['job' => $job->title, 'target' => (string) $bestTitle]] : ['title_past', ['job' => $job->title, 'target' => (string) $bestTitle]]);

        $js = Text::seniority($job->title); $cs = $c->targetSeniority ?? $c->seniority;
        $comp['seniority'] = ($js !== null && $cs !== null) ? [100, 60, 20, 0, 0, 0][min(5, abs($js - $cs))] : null;
        $d['seniority'] = $comp['seniority'] === null ? [$js === null ? 'seniority_job_unknown' : 'seniority_cand_unknown'] : ['seniority_cmp', ['job' => self::LEVELS[$js], 'you' => self::LEVELS[$cs], 'basis' => $c->targetSeniority !== null ? 'your target' : 'your CV']];

        [$comp['location'], $d['location']] = self::locationDetail($c, $job);

        $comp['employment_type'] = ($c->employmentTypes && $job->employment_type) ? (in_array($job->employment_type, $c->employmentTypes, true) ? 100 : 30) : null;
        $d['employment_type'] = $comp['employment_type'] === null ? ['employment_unknown'] : ['employment_cmp', ['job' => str_replace('_', ' ', $job->employment_type)]];

        [$comp['salary'], $d['salary']] = self::salary($c, $job);
        [$comp['remote'], $d['remote']] = self::remote($c, $job);

        $sum = 0.0; $den = 0.0;
        foreach ($comp as $k => $v) {
            if ($v !== null && ($w[$k] ?? 0) > 0) { $sum += $w[$k] * $v; $den += $w[$k]; }
        }
        $score = $den > 0 ? (int) round($sum / $den) : 0;

        // Fit gate: location, salary, remote and experience can all be perfect for a job that has nothing to do with the candidate's work.
        // So when title and skills (the two criteria that say whether the ROLE fits) both fail, the score is capped; when neither can be computed it is capped at 50.
        $rs = 0.0; $rd = 0.0;
        foreach (['title', 'skills'] as $k) { if ($comp[$k] !== null && ($w[$k] ?? 0) > 0) { $rs += $w[$k] * $comp[$k]; $rd += $w[$k]; } }
        $relevance = $rd > 0 ? (int) round($rs / $rd) : null;
        $gate = null;
        if ($relevance === null) { $gate = ['relevance' => null, 'cap' => self::CAP_UNKNOWN]; }
        elseif ($relevance < self::GATE_BELOW) { $gate = ['relevance' => $relevance, 'cap' => self::CAP_MISS]; }
        if ($gate && $score > $gate['cap']) { $gate['applied'] = true; $gate['raw'] = $score; $score = $gate['cap']; } elseif ($gate) { $gate['applied'] = false; }

        $out = ['score' => $score, 'components' => collect($comp)->map(fn ($v, $k) => ['score' => $v, 'weight' => $w[$k] ?? 0, 'status' => self::status($v), 'note' => $d[$k] ?? null])->all(),
            'gate' => $gate, 'matching_skills' => array_slice($matching, 0, 40), 'missing_skills' => array_slice($missing, 0, 40)];
        [$out['strengths'], $out['weaknesses']] = self::notes($comp, $matching, $missing, $c, $job, $req);
        $out['explanation'] = self::explain($score, $comp, $matching, $missing, $den);

        return $out;
    }

    /** @return array{0:?int,1:array} */
    private static function locationDetail(Candidate $c, Job $job): array
    {
        $remote = $job->workplace_type === 'remote';
        $cityHit = $job->city && $c->cities && collect($c->cities)->contains(fn ($x) => mb_strtolower(trim($x)) === mb_strtolower($job->city));
        if ($cityHit && ! $remote) { return [100, ['location_city', ['city' => $job->city]]]; }
        if ($job->country && $c->country && strcasecmp($job->country, $c->country) === 0) { return [100, ['location_country', ['country' => $job->country]]]; }
        if ($job->country && in_array($job->country, $c->countries, true)) { return [90, ['location_pref_country', ['country' => $job->country]]]; }
        if ($remote) {
            if ($job->country) { return $c->relocation === 'yes' ? [60, ['location_remote_other', ['country' => $job->country]]] : [40, ['location_remote_other', ['country' => $job->country]]]; }

            return [60, ['location_remote_nocountry']];
        }
        if ($job->country && ($c->country || $c->countries)) { return [$c->relocation === 'yes' ? 50 : ($c->relocation === 'maybe' ? 30 : 5), ['location_other_country', ['country' => $job->country]]]; }

        return [null, [$job->country ? 'location_cand_unknown' : 'location_job_unknown']];
    }

    /** Salary floor: compared in USD per year only when both sides state a period and the currency has a listed rate. Otherwise "not computed". */
    private static function salary(Candidate $c, Job $job): array
    {
        if (! $c->expectedSalary) { return [null, ['salary_no_floor']]; }
        $fieldSet = (bool) $job->salary_max;
        $jMax = $fieldSet ? $job->salary_max : $job->salary_text_max;
        $jMin = $fieldSet ? $job->salary_min : $job->salary_text_min;
        $jCur = $fieldSet ? $job->salary_currency : $job->salary_text_currency;
        if (! $jMax && ! $jMin) { return [null, ['salary_job_none']]; }
        if (! $c->currency) { return [null, ['salary_floor_currency']]; }
        if (! $c->floorPeriod) { return [null, ['salary_floor_period']]; }
        $mult = ['hour' => 2080, 'month' => 12, 'year' => 1][$c->floorPeriod] ?? null;
        $rate = config('fx.to_usd')[strtoupper($c->currency)] ?? null;
        if (! $mult || ! $rate) { return [null, ['salary_floor_currency']]; }
        $open = ! $jMax;   // "from X": only a lower bound is known
        $val = $open ? $jMin : $jMax;
        if ($job->salary_period && $jCur && strcasecmp($jCur, $c->currency) === 0 && $job->salary_period === $c->floorPeriod) {
            $max = (float) $val; $floor = (float) $c->expectedSalary; $cur = strtoupper($c->currency); $per = $c->floorPeriod; $est = false;
        } elseif ($open ? $job->salary_min_usd_year : $job->salary_max_usd_year) {
            $max = (float) ($open ? $job->salary_min_usd_year : $job->salary_max_usd_year); $floor = $c->expectedSalary * $mult * $rate; $cur = 'USD'; $per = 'year'; $est = true;
        } else {
            return [null, [$job->salary_period ? 'salary_job_currency' : 'salary_job_period']];
        }
        if ($open && $max < $floor) { return [null, ['salary_from_only']]; }   // a lower bound below your floor says nothing about the real pay
        $score = $max >= $floor ? 100 : (int) round(100 * $max / $floor);

        return [$score, [$open ? 'salary_from_reaches' : ($max >= $floor ? 'salary_reaches' : 'salary_below'), ['max' => (int) round($max), 'floor' => (int) round($floor), 'cur' => $cur, 'per' => $per, 'est' => $est ? 'estimated with a fixed rate table' : 'same currency and period']]];
    }

    /** Workplace type against the candidate's remote preference. Unknown when either side did not say. */
    private static function remote(Candidate $c, Job $job): array
    {
        $pref = $c->remotePref;
        if (! $pref || $pref === 'any') { return [null, [$pref === 'any' ? 'remote_any' : 'remote_cand_unknown']]; }
        $type = $job->workplace_type;
        if (! in_array($type, ['remote', 'hybrid', 'onsite'], true)) { return [null, ['remote_job_unknown']]; }
        $grid = ['remote' => ['remote' => 100, 'hybrid' => 50, 'onsite' => 10], 'hybrid' => ['remote' => 70, 'hybrid' => 100, 'onsite' => 60], 'onsite' => ['remote' => 30, 'hybrid' => 70, 'onsite' => 100]];
        $score = $grid[$pref][$type];
        $note = ['remote_cmp', ['job' => ucfirst($type), 'you' => ucfirst($pref)]];
        // A remote job that its own text limits to other regions is not remote for a candidate in Gulf/Egypt.
        if ($type === 'remote' && $job->remote_eligibility === 'other_regions' && in_array($c->country, \App\Services\Jobs\JobSearch::GULF_EGYPT, true)) {
            return [10, ['remote_restricted', ['country' => $c->country]]];
        }

        return [$score, $note];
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
