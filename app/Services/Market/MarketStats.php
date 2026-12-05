<?php

namespace App\Services\Market;

use App\Models\Job;
use App\Models\MarketSnapshot;
use Illuminate\Support\Facades\DB;

/** Market intelligence from our own jobs table only. No external calls, no AI: every figure is a count or an average over real rows. */
class MarketStats
{
    /** Computes the full snapshot and stores it. */
    public static function snapshot(): MarketSnapshot
    {
        $active = Job::where('status', 'active');

        return MarketSnapshot::create([
            'active_jobs' => (clone $active)->count(),
            'computed_at' => now(),
            'payload' => [
                'overview' => self::overview(),
                'skills' => self::skillsDemand(),
                'salaries' => self::salaryBenchmarks(),
            ],
        ]);
    }

    /** Latest stored snapshot, or a fresh one when none exists. */
    public static function latest(): ?MarketSnapshot
    {
        return MarketSnapshot::orderByDesc('id')->first();
    }

    /** Jobs by country, workplace-type share, top companies, new-per-week for the last 4 weeks. */
    public static function overview(): array
    {
        $byCountry = Job::where('status', 'active')->whereNotNull('country')->where('country', '!=', '')
            ->selectRaw('country, count(*) as n')->groupBy('country')->orderByDesc('n')->orderBy('country')->limit(15)->pluck('n', 'country')->all();
        $byWorkplace = Job::where('status', 'active')->whereNotNull('workplace_type')
            ->selectRaw('workplace_type, count(*) as n')->groupBy('workplace_type')->orderByDesc('n')->orderBy('workplace_type')->pluck('n', 'workplace_type')->all();
        $companies = Job::where('status', 'active')
            ->selectRaw('company_name, count(*) as n')->groupBy('company_name')->orderByDesc('n')->orderBy('company_name')->limit(10)->pluck('n', 'company_name')->all();
        $weeks = [];
        for ($i = 3; $i >= 0; $i--) {
            $from = now()->subWeeks($i)->startOfWeek(); $to = (clone $from)->endOfWeek();
            $weeks[] = ['week' => $from->toDateString(), 'new' => Job::whereBetween('first_discovered_at', [$from, $to])->count()];
        }

        return ['by_country' => $byCountry, 'by_workplace' => $byWorkplace, 'top_companies' => $companies, 'new_per_week' => $weeks];
    }

    /** How many active job texts name each known skill (same extraction the matching and skills-gap features use). */
    public static function skillsDemand(int $limit = 25): array
    {
        $counts = [];
        Job::where('status', 'active')->select(['id', 'title', 'description'])->orderBy('id')
            ->chunk(500, function ($jobs) use (&$counts) {
                foreach ($jobs as $j) {
                    foreach (\App\Services\Matching\Text::skills($j->title.' '.(string) $j->description) as $skill => $category) { $counts[$skill] = ($counts[$skill] ?? 0) + 1; }
                }
            });
        arsort($counts);

        return array_slice($counts, 0, $limit, true);
    }

    /** Salary benchmarks per normalized title: USD yearly estimates only, and only where a period was stated (Phase A rules). */
    public static function salaryBenchmarks(int $limit = 20): array
    {
        $rows = Job::where('status', 'active')->whereNotNull('salary_min_usd_year')
            ->selectRaw('normalized_title, count(*) as n, min(salary_min_usd_year) as lo, round(avg((salary_min_usd_year + salary_max_usd_year) / 2)) as mid, max(salary_max_usd_year) as hi')
            ->groupBy('normalized_title')->having('n', '>=', 2)->orderByDesc('n')->orderBy('normalized_title')->limit($limit)->get();

        return $rows->map(fn ($r) => ['title' => $r->normalized_title, 'jobs' => (int) $r->n, 'min' => (int) $r->lo, 'median' => (int) $r->mid, 'max' => (int) $r->hi])->all();
    }
}
