<?php

namespace App\Services\Sources;

use App\Models\Job;

class StaleJobExpirer
{
    /**
     * Expires active jobs not seen for $days, but only when every source that lists the job
     * completed a successful scan after the job was last seen. A failing source never expires jobs.
     */
    public function run(int $days = 14): int
    {
        return Job::where('status', 'active')
            ->where('last_seen_at', '<', now()->subDays($days))
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('source_job_records as r')->join('sources as s', 's.id', '=', 'r.source_id')
                    ->whereColumn('r.job_id', 'jobs.id')
                    ->where(function ($w) {
                        $w->whereNull('s.last_success_at')->orWhereColumn('s.last_success_at', '<=', 'jobs.last_seen_at');
                    });
            })
            ->update(['status' => 'expired', 'expired_at' => now()]);
    }
}
