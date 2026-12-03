<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BoardsVerify extends Command
{
    protected $signature = 'boards:verify';
    protected $description = 'Read-only data checks on jobs stored from Greenhouse and Lever (links, locations, duplicates, per-board stats)';

    public function handle(): int
    {
        $rec = fn () => DB::table('source_job_records as r')->join('sources as s', 's.id', '=', 'r.source_id')->whereIn('s.key', ['greenhouse', 'lever']);
        $this->line('records: '.$rec()->count());
        $this->line('non-https original_url: '.$rec()->where('r.original_url', 'not like', 'https://%')->count());
        $this->line('empty original_url: '.$rec()->where(fn ($q) => $q->whereNull('r.original_url')->orWhere('r.original_url', ''))->count());
        $hosts = $rec()->selectRaw("SUBSTRING_INDEX(SUBSTRING_INDEX(r.original_url,'/',3),'/',-1) h, count(*) c")->groupBy('h')->orderByDesc('c')->limit(12)->get();
        $this->line('link hosts: '.$hosts->map(fn ($x) => "{$x->h}={$x->c}")->implode(', '));
        $ids = DB::table('jobs as j')->join('source_job_records as r', 'r.job_id', '=', 'j.id')->join('sources as s', 's.id', '=', 'r.source_id')->whereIn('s.key', ['greenhouse', 'lever']);
        $this->line('jobs with blank location: '.(clone $ids)->where(fn ($q) => $q->whereNull('j.location')->orWhere('j.location', ''))->distinct()->count('j.id'));
        $this->line('jobs with country inferred: '.(clone $ids)->whereNotNull('j.country')->distinct()->count('j.id').' of '.(clone $ids)->distinct()->count('j.id'));
        $this->line('jobs in Egypt/UAE/Saudi/Qatar/Kuwait/Bahrain/Oman: '.(clone $ids)->whereIn('j.country', ['Egypt', 'United Arab Emirates', 'Saudi Arabia', 'Qatar', 'Kuwait', 'Bahrain', 'Oman'])->distinct()->count('j.id'));
        $this->line('apply link differs from original link: '.$rec()->whereColumn('r.application_url', '!=', 'r.original_url')->count());
        $this->line('duplicate fingerprints: '.DB::table('jobs')->selectRaw('fingerprint, count(*) c')->groupBy('fingerprint')->having('c', '>', 1)->get()->count());
        $this->line('jobs with >1 source record: '.DB::table('source_job_records')->selectRaw('job_id')->groupBy('job_id')->havingRaw('count(*) > 1')->get()->count());
        $this->line('cross-source merges (greenhouse/lever with remotive/remoteok): '.DB::table('source_job_records as a')->join('source_job_records as b', 'a.job_id', '=', 'b.job_id')->whereColumn('a.source_id', '<', 'b.source_id')->count());
        $this->line('per-board scans (latest):');
        foreach (DB::table('source_scan_logs as l')->join('company_career_pages as p', 'p.id', '=', 'l.company_career_page_id')->orderBy('l.id')->get(['p.board_slug', 'l.outcome', 'l.fetched_count', 'l.created_count', 'l.merged_count', 'l.updated_count', 'l.rejected_count', 'l.failed_count']) as $x) {
            $this->line(sprintf('  %-15s %-12s fetched=%d new=%d merged=%d updated=%d rejected=%d failed=%d', $x->board_slug, $x->outcome, $x->fetched_count, $x->created_count, $x->merged_count, $x->updated_count, $x->rejected_count, $x->failed_count));
        }

        return 0;
    }
}
