<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\Jobs\JobIntelligence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Fills the derived columns for existing jobs in chunks. Writes only the new columns, never source fields or updated_at. Safe to re-run. */
class BackfillJobIntelligence extends Command
{
    protected $signature = 'jobs:backfill-intelligence {--chunk=500} {--all : recompute rows that already have values}';
    protected $description = 'Backfill remote eligibility, quality score and normalised salary for existing jobs';

    public function handle(): int
    {
        $n = 0;
        $q = Job::withTrashed()->orderBy('id');
        if (! $this->option('all')) { $q->whereNull('quality_scored_at'); }
        $q->chunkById((int) $this->option('chunk'), function ($jobs) use (&$n) {
            foreach ($jobs as $j) {
                DB::table('jobs')->where('id', $j->id)->update(JobIntelligence::attributes($j));
                $n++;
            }
        });
        $this->info("Updated $n jobs.");

        return self::SUCCESS;
    }
}
