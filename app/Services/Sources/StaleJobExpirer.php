<?php

namespace App\Services\Sources;

use App\Models\Job;

class StaleJobExpirer
{
    /**
     * Expires active jobs not seen for $days, but only when every source that lists the job
     * completed a successful scan after the job was last seen. A failing source never expires jobs.
     */
    /**
     * Expires active jobs whose every source record carries a past expiry date (Himalayas expiryDate, Jobicy expiryDate).
     * A record with no expiry keeps the job alive. Rows are never deleted.
     */
    public function bySourceExpiry(): int
    {
        $now = now()->timestamp;
        $expired = [];
        $alive = [];
        \Illuminate\Support\Facades\DB::table('source_job_records as r')->join('jobs as j', 'j.id', '=', 'r.job_id')->where('j.status', 'active')
            ->whereNotNull('r.raw_payload')->select('r.id', 'r.job_id', 'r.raw_payload')->orderBy('r.id')->chunk(1000, function ($rows) use (&$expired, &$alive, $now) {
                foreach ($rows as $row) {
                    $e = json_decode($row->raw_payload, true)['expiry'] ?? null;
                    $ts = is_numeric($e) ? (int) $e : ($e ? strtotime((string) $e) : false);
                    if ($ts && $ts < $now) { $expired[$row->job_id] = true; } else { $alive[$row->job_id] = true; }
                }
            });
        // Records without raw expiry were not in the scan above only when raw_payload is null: treat those as alive too.
        $withNull = \Illuminate\Support\Facades\DB::table('source_job_records')->whereNull('raw_payload')->whereIn('job_id', array_keys($expired))->pluck('job_id')->flip()->all();
        $ids = array_keys(array_diff_key($expired, $alive, $withNull));
        $n = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $n += Job::whereIn('id', $chunk)->where('status', 'active')->update(['status' => 'expired', 'expired_at' => now()]);
        }

        return $n;
    }

    public function run(int $days = 60): int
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
