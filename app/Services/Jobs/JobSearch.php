<?php

namespace App\Services\Jobs;

use App\Models\Job;
use Illuminate\Database\Eloquent\Builder;

/** Real search over the jobs table in MySQL. Uses indexes and a FULLTEXT index; no fake data. */
class JobSearch
{
    /** Gulf & Egypt scope. A job matches only when its stored country is one of these (from its own location text). */
    public const GULF_EGYPT = ['Egypt', 'Saudi Arabia', 'United Arab Emirates', 'Oman', 'Qatar', 'Kuwait', 'Bahrain'];

    public const SORTS = ['newest', 'oldest', 'salary_high', 'company', 'relevance'];

    public static function filters(array $in): array
    {
        $f = [];
        foreach (['q', 'country', 'city', 'employment_type', 'experience_level', 'company'] as $k) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v !== '') { $f[$k] = mb_substr($v, 0, 120); }
        }
        $f['remote'] = filter_var($in['remote'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $f['gulf_only'] = filter_var($in['gulf_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $f['source'] = isset($in['source']) && ctype_digit((string) $in['source']) ? (int) $in['source'] : null;
        $f['salary_min'] = isset($in['salary_min']) && ctype_digit((string) $in['salary_min']) ? (int) $in['salary_min'] : null;
        $sort = $in['sort'] ?? 'newest';
        $f['sort'] = in_array($sort, self::SORTS, true) ? $sort : 'newest';

        return $f;
    }

    public static function query(array $in, ?int $userId = null): Builder
    {
        $f = self::filters($in);
        $q = Job::query()->where('jobs.status', 'active');

        $term = $f['q'] ?? null;
        if ($term !== null) {
            if (mb_strlen($term) >= 3 && ! preg_match('/[+\-><()~*"@]/', $term)) {
                $boolean = collect(preg_split('/\s+/', $term))->map(fn ($w) => '+'.$w.'*')->implode(' ');
                $q->where(function ($w) use ($boolean, $term) {
                    $w->whereRaw('MATCH(jobs.title, jobs.description) AGAINST (? IN BOOLEAN MODE)', [$boolean])
                        ->orWhere('jobs.company_name', 'like', '%'.self::like($term).'%');
                });
                if ($f['sort'] === 'relevance') {
                    $q->orderByRaw('MATCH(jobs.title, jobs.description) AGAINST (? IN BOOLEAN MODE) DESC', [$boolean]);
                }
            } else {
                $q->where(fn ($w) => $w->where('jobs.title', 'like', '%'.self::like($term).'%')->orWhere('jobs.company_name', 'like', '%'.self::like($term).'%'));
            }
        }
        if ($f['gulf_only']) { $q->whereIn('jobs.country', self::GULF_EGYPT); }
        // Gulf & Egypt Only + Remote shows only jobs whose description explicitly says candidates in the target countries may do the remote work (text reading, not employer-verified; user decision 2026-12-02, narrowed 2026-12-02).
        if ($f['gulf_only'] && $f['remote']) { $q->where('jobs.remote_eligibility', 'explicit_allowed'); }
        if (isset($f['country'])) { $q->where('jobs.country', $f['country']); }
        if (isset($f['city'])) { $q->where('jobs.city', $f['city']); }
        if ($f['remote']) { $q->where('jobs.workplace_type', 'remote'); }
        if (isset($f['employment_type'])) { $q->where('jobs.employment_type', $f['employment_type']); }
        if (isset($f['experience_level'])) { $q->where('jobs.experience_level', $f['experience_level']); }
        if (isset($f['company'])) { $q->where('jobs.company_name', 'like', '%'.self::like($f['company']).'%'); }
        if ($f['salary_min'] !== null) {
            // Only jobs that state a salary can match. A stated range matches when its top reaches the requested minimum.
            $q->whereNotNull('jobs.salary_max')->where('jobs.salary_max', '>=', $f['salary_min']);
        }
        if ($f['source'] !== null) {
            $q->whereExists(fn ($e) => $e->selectRaw('1')->from('source_job_records as r')->whereColumn('r.job_id', 'jobs.id')->where('r.source_id', $f['source']));
        }

        match ($f['sort']) {
            'oldest' => $q->orderBy('jobs.published_at')->orderBy('jobs.id'),
            'salary_high' => $q->orderByRaw('jobs.salary_max IS NULL')->orderByDesc('jobs.salary_max')->orderByDesc('jobs.id'),
            'company' => $q->orderBy('jobs.company_name')->orderByDesc('jobs.id'),
            'relevance' => $q->orderByDesc('jobs.published_at')->orderByDesc('jobs.id'),
            default => $q->orderByRaw('jobs.published_at IS NULL')->orderByDesc('jobs.published_at')->orderByDesc('jobs.id'),
        };

        return $q;
    }

    private static function like(string $s): string
    {
        return addcslashes($s, '%_\\');
    }

    /** Distinct values for filter dropdowns, from active jobs only. */
    public static function options(): array
    {
        $col = fn (string $c) => Job::where('status', 'active')->whereNotNull($c)->distinct()->orderBy($c)->limit(200)->pluck($c)->all();

        return [
            'countries' => $col('country'), 'cities' => $col('city'),
            // Only canonical values are offered: raw source strings ("Full-time (Salary)", "Stage") would all render as "Unknown".
            'employment_types' => array_values(array_intersect($col('employment_type'), array_keys(\App\Support\Labels::SETS['employment']))),
            'experience_levels' => array_values(array_intersect($col('experience_level'), array_keys(\App\Support\Labels::SETS['experience']))),
            'sources' => \App\Models\Source::whereExists(fn ($e) => $e->selectRaw('1')->from('source_job_records as r')->whereColumn('r.source_id', 'sources.id'))->orderBy('name')->get(['id', 'name']),
        ];
    }
}
