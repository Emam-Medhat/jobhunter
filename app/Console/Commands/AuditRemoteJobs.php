<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\Jobs\JobSearch;
use App\Services\Jobs\RemoteEligibility;
use Illuminate\Console\Command;

/** Read-only: lists how remote jobs inside the Gulf & Egypt scope read on eligibility. Changes nothing. */
class AuditRemoteJobs extends Command
{
    protected $signature = 'jobs:audit-remote {--list : print every job}';
    protected $description = 'Read-only audit of remote jobs in the Gulf & Egypt filter (text reading, not verified eligibility)';

    public function handle(): int
    {
        $counts = [];
        Job::where('status', 'active')->whereIn('country', JobSearch::GULF_EGYPT)
            ->where(fn ($q) => $q->where('workplace_type', 'remote')->orWhere('location', 'like', '%remote%'))
            ->orderBy('id')->each(function (Job $j) use (&$counts) {
                $c = RemoteEligibility::classify($j->location, $j->description);
                $counts[$c] = ($counts[$c] ?? 0) + 1;
                if ($this->option('list')) { $this->line("$c | {$j->id} | {$j->location} | ".mb_substr($j->title, 0, 50)); }
            });
        ksort($counts);
        foreach ($counts as $k => $n) { $this->line(str_pad($k, 14).$n); }
        $this->line('total         '.array_sum($counts));

        return self::SUCCESS;
    }
}
