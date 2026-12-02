<?php

namespace App\Livewire\Admin;

use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class JobIntelligence extends Component
{
    public function render()
    {
        abort_unless(auth()->user()->can('jobs.manage'), 403);
                $sources = DB::table('sources')->orderBy('name')->get(['id', 'name', 'enabled'])->map(function ($s) {
            $s->r = \App\Services\Sources\SourceReliability::for($s->id);
            $s->last = DB::table('source_scan_logs')->where('source_id', $s->id)->max('started_at');
            $s->records = DB::table('source_job_records')->where('source_id', $s->id)->count();

            return $s;
        });
        $elig = Job::query()->selectRaw('remote_eligibility e, COUNT(*) c')->groupBy('e')->pluck('c', 'e')->all();
        $fresh = Job::query()->selectRaw("SUM(last_seen_at >= ?) d7, SUM(last_seen_at < ? AND last_seen_at >= ?) d30, SUM(last_seen_at < ? OR last_seen_at IS NULL) older", [now()->subDays(7), now()->subDays(7), now()->subDays(30), now()->subDays(30)])->first();
        $quality = Job::query()->selectRaw('SUM(completeness_score >= 75) high, SUM(completeness_score >= 50 AND completeness_score < 75) mid, SUM(completeness_score < 50) low, SUM(completeness_score IS NULL) unscored, AVG(completeness_score) avg, SUM(quality_score >= 75) qhigh, SUM(quality_score >= 50 AND quality_score < 75) qmid, SUM(quality_score < 50) qlow, AVG(quality_score) qavg')->first();
        $runs = DB::table('source_scan_logs')->join('sources', 'sources.id', '=', 'source_scan_logs.source_id')->orderByDesc('source_scan_logs.started_at')->limit(15)
            ->get(['sources.name', 'source_scan_logs.outcome', 'source_scan_logs.http_status', 'source_scan_logs.fetched_count', 'source_scan_logs.created_count', 'source_scan_logs.started_at']);

        return view('livewire.admin.job-intelligence', ['total' => Job::count(), 'sources' => $sources, 'elig' => $elig, 'fresh' => $fresh, 'quality' => $quality, 'runs' => $runs]);
    }
}
