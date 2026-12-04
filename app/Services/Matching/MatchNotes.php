<?php

namespace App\Services\Matching;

/** Turns the stored [code, params] note of a criterion into a sentence in the CURRENT locale. Nothing translated is stored. */
class MatchNotes
{
    public static function render(?array $note): ?string
    {
        if (! $note) { return null; }
        [$code, $p] = [$note[0], $note[1] ?? []];
        $money = in_array($code, ['salary_reaches', 'salary_below', 'salary_from_reaches'], true) && isset($p['per']);
        if ($money) {   // amounts and units are formatted for the current language; the number is isolated so bidi cannot reorder it
            $unit = self::currencyName((string) $p['cur']).'/'.self::periodName((string) $p['per']);
            $p['max'] = self::amount($p['max']).' '.$unit; $p['floor'] = self::amount($p['floor']).' '.$unit; 
            unset($p['per']);
        }
        if ($code === 'experience_cmp') {
            $p['req'] = trans_choice(':count year|:count years', is_numeric($p['req']) ? (float) $p['req'] : 0, ['count' => self::num($p['req'])]);
            $p['you'] = trans_choice(':count year|:count years', is_numeric($p['you']) ? (float) $p['you'] : 0, ['count' => self::num($p['you'])]);
        }
        if (in_array($code, ['skills_cmp', 'skills_cmp_few'], true)) {
            $p['total'] = trans_choice(':count skill|:count skills', (int) $p['total'], ['count' => (int) $p['total']]);
        }
        $fixed = $money || $code === 'experience_cmp' || isset($p['total']) && str_contains((string) $p['total'], ' ');   // these were already built for the current language
        $p = array_map(fn ($v) => is_string($v) && (! $fixed || in_array($v, ['estimated with a fixed rate table', 'same currency and period'], true)) ? __($v) : $v, $p);
        $p = array_map(fn ($v) => is_float($v) && ! $money ? rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') : $v, $p);

        return match ($code) {
            'title_unknown' => __('No target title or past title to compare.'),
            'title_target' => __('Job title ":job" compared with your target title ":target".', $p),
            'title_past' => __('Job title ":job" compared with a title from your CV: ":target".', $p),
            'seniority_cmp' => __('The job reads as :job level; you are :you (:basis).', $p),
            'seniority_job_unknown' => __('The job title does not state a seniority level.'),
            'seniority_cand_unknown' => __('Your seniority is not known. Set a target level.'),
            'skills_cmp' => __(':have of :total the job mentions are in your profile.', $p),
            'skills_cmp_few' => __(':have of :total the job mentions are in your profile. The job names few skills, so it is scored out of :min.', $p),
            'skills_none_named' => __('The posting names no skills we recognise, so skills did not affect the score.'),
            'experience_cmp' => __('The job asks for about :req; you have :you.', $p),
            'experience_job_unknown' => __('The posting does not state years of experience.'),
            'experience_cand_unknown' => __('Your years of experience are not known.'),
            'location_city' => __('The job is in :city, one of your cities.', $p),
            'location_country' => __('The job is in :country, where you are.', $p),
            'location_pref_country' => __(':country is one of your preferred countries.', $p),
            'location_remote_other' => __('Remote, with the employer in :country. Whether you can work from your country is not stated.', $p),
            'location_remote_nocountry' => __('Remote with no country stated, so eligibility for your country is unknown.'),
            'location_other_country' => __('The job is in :country, outside your places.', $p),
            'location_cand_unknown' => __('Your places are not set.'),
            'location_job_unknown' => __('The job does not state a location.'),
            'employment_cmp' => __('The job is :job.', $p),
            'employment_unknown' => __('Employment type is not set on your side or the job\'s.'),
            'salary_no_floor' => __('You have not set a salary floor.'),
            'salary_job_none' => __('The job states no salary.'),
            'salary_floor_currency' => __('Your salary floor has no currency, or its currency has no rate in our table.'),
            'salary_floor_period' => __('Say whether your salary floor is per hour, month or year.'),
            'salary_job_period' => __('The job states a salary but not whether it is per hour, month or year.'),
            'salary_job_currency' => __('The job\'s salary cannot be compared with yours.'),
            'salary_reaches' => __('The job pays up to :max, which reaches your floor of :floor (:est).', $p),
            'salary_below' => __('The job pays up to :max, below your floor of :floor (:est).', $p),
            'salary_from_reaches' => __('The job pays from :max, which already reaches your floor of :floor (:est).', $p),
            'salary_from_only' => __('The job states only a starting salary, below your floor, so the real pay is unknown.'),
            'remote_any' => __('You are open to any workplace type.'),
            'remote_cand_unknown' => __('You have not set a remote preference.'),
            'remote_job_unknown' => __('The job does not say remote, hybrid or on-site.'),
            'remote_cmp' => __('The job is :job; you prefer :you.', $p),
            'remote_restricted' => __('Marked remote, but the posting limits it to other regions, and you are in :country.', $p),
            default => null,
        };
    }

    private static function num(mixed $v): string { return is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.') : (string) $v; }

    /** 183800 -> "183,800", wrapped in left-to-right isolates in right-to-left languages. */
    private static function amount(mixed $v): string
    {
        $n = number_format((float) $v);

        return in_array(app()->getLocale(), ['ar'], true) ? "\u{2066}".$n."\u{2069}" : $n;
    }

    private static function currencyName(string $code): string { return \Illuminate\Support\Facades\Lang::has('currency:'.$code) ? __('currency:'.$code) : $code; }

    private static function periodName(string $per): string { return \Illuminate\Support\Facades\Lang::has('period:'.$per) ? __('period:'.$per) : $per; }

    public static function statusLabel(string $s): string
    {
        return match ($s) { 'match' => __('Matched'), 'partial' => __('Partly'), 'miss' => __('Not matched'), default => __('Not computed') };
    }

    /** Distinct sentences used by the views and tests, so ar.json can be checked for completeness. */
    public const CODES = ['title_unknown', 'title_target', 'title_past', 'seniority_cmp', 'seniority_job_unknown', 'seniority_cand_unknown', 'skills_cmp', 'skills_cmp_few', 'skills_none_named', 'experience_cmp', 'experience_job_unknown', 'experience_cand_unknown', 'location_city', 'location_country', 'location_pref_country', 'location_remote_other', 'location_remote_nocountry', 'location_other_country', 'location_cand_unknown', 'location_job_unknown', 'employment_cmp', 'employment_unknown', 'salary_no_floor', 'salary_job_none', 'salary_floor_currency', 'salary_floor_period', 'salary_job_period', 'salary_job_currency', 'salary_reaches', 'salary_below', 'salary_from_reaches', 'salary_from_only', 'remote_any', 'remote_cand_unknown', 'remote_job_unknown', 'remote_cmp', 'remote_restricted'];
}
