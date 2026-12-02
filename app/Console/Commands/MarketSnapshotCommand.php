<?php

namespace App\Console\Commands;

use App\Services\Market\MarketStats;
use Illuminate\Console\Command;

/** Stores a market intelligence snapshot. Aggregates over our own jobs table only; no external calls. */
class MarketSnapshotCommand extends Command
{
    protected $signature = 'market:snapshot';
    protected $description = 'Compute and store a market intelligence snapshot from the jobs table';

    public function handle(): int
    {
        $s = MarketStats::snapshot();
        $this->info("Snapshot #{$s->id}: {$s->active_jobs} active jobs, ".count($s->payload['skills']).' skills, '.count($s->payload['salaries']).' salary benchmarks.');

        return self::SUCCESS;
    }
}
