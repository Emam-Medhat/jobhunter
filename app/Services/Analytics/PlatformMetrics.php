<?php

namespace App\Services\Analytics;

use App\Models\Application;
use App\Models\ApplicationInterview;
use App\Models\Company;
use App\Models\Job;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Real counts for the admin analytics page. Every number here comes from the database as it is;
 * nothing is estimated and a zero is shown as zero.
 */
class PlatformMetrics
{
    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            'users' => $this->users(),
            'jobs' => $this->jobs(),
            'applications' => $this->applications(),
            'activity' => $this->activity(),
            'signups' => $this->signups(),
            'topCompanies' => $this->topCompanies(),
        ];
    }

    /** @return array<string, int> */
    private function users(): array
    {
        return [
            'total' => User::count(),
            'new7' => User::where('created_at', '>=', now()->subDays(7))->count(),
            'new30' => User::where('created_at', '>=', now()->subDays(30))->count(),
            'verified' => User::whereNotNull('email_verified_at')->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function jobs(): array
    {
        return [
            'total' => Job::count(),
            'new7' => Job::where('created_at', '>=', now()->subDays(7))->count(),
            'byStatus' => Job::select('status', DB::raw('count(*) as total'))
                ->groupBy('status')->orderByDesc('total')->pluck('total', 'status')->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function applications(): array
    {
        $byStage = Application::select('stage', DB::raw('count(*) as total'))
            ->groupBy('stage')->pluck('total', 'stage')->all();

        // Show every stage in the user's order, including the ones nobody is in yet.
        $ordered = [];
        foreach (array_keys(Application::STAGES) as $key) {
            $ordered[$key] = (int) ($byStage[$key] ?? 0);
        }

        return [
            'total' => Application::count(),
            'byStage' => $ordered,
            'interviewsUpcoming' => ApplicationInterview::where('scheduled_at', '>=', now())->count(),
        ];
    }

    /** @return array<string, int> */
    private function activity(): array
    {
        return [
            'messages' => Message::count(),
            'posts' => Post::count(),
            'companies' => Company::count(),
        ];
    }

    /** Signups per day for the last 14 days, days with nobody missing nothing. @return array<string, int> */
    private function signups(): array
    {
        $rows = User::where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->select(DB::raw('date(created_at) as day'), DB::raw('count(*) as total'))
            ->groupBy('day')->pluck('total', 'day')->all();

        $out = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $out[$day] = (int) ($rows[$day] ?? 0);
        }

        return $out;
    }

    /** @return array<int, array{name:string,jobs:int}> */
    private function topCompanies(int $limit = 5): array
    {
        return Company::query()
            ->select('companies.name', DB::raw('count(jobs.id) as jobs'))
            ->join('jobs', 'jobs.company_id', '=', 'companies.id')
            ->groupBy('companies.id', 'companies.name')
            ->orderByDesc('jobs')->limit($limit)->get()
            ->map(fn ($r) => ['name' => $r->name, 'jobs' => (int) $r->jobs])->all();
    }
}
