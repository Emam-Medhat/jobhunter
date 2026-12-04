<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\Sources\Normalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** One-off, additive: maps raw stored job types ("Full Time", "Teilzeitbeschäftigung") to the five canonical values. Unknown words stay as they are; nothing is deleted. */
class JobsNormalizeEmploymentType extends Command
{
    protected $signature = 'jobs:normalize-employment-type {--dry-run}';
    protected $description = 'Map raw employment_type strings to canonical values where the meaning is clear';

    private const CANON = ['full_time', 'part_time', 'contract', 'freelance', 'internship'];

    public function handle(): int
    {
        $this->line('Environment: '.app()->environment().', database: '.DB::connection()->getDatabaseName());
        $raw = Job::whereNotNull('employment_type')->whereNotIn('employment_type', self::CANON)->select('employment_type', DB::raw('count(*) c'))->groupBy('employment_type')->get();
        $changed = 0; $kept = 0;
        foreach ($raw as $r) {
            $to = Normalizer::employmentType($r->employment_type);
            if ($to === null) {
                $kept += $r->c;
                $this->line(sprintf('keep   %-40s %d rows', $r->employment_type, $r->c));
                continue;
            }
            $changed += $r->c;
            $this->line(sprintf('map    %-40s -> %-10s %d rows', $r->employment_type, $to, $r->c));
            if (! $this->option('dry-run')) {
                DB::table('jobs')->where('employment_type', $r->employment_type)->update(['employment_type' => $to]);
            }
        }
        $this->info(($this->option('dry-run') ? 'DRY RUN. ' : '')."Rows changed: {$changed}. Rows left as they were: {$kept}.");

        return self::SUCCESS;
    }
}
