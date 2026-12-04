<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Services\Sources\HimalayasBackfill;
use Illuminate\Console\Command;

class SourcesBackfill extends Command
{
    protected $signature = 'sources:backfill {key=himalayas} {--pages=50 : pages this run (hard cap 100)} {--gap=1000 : milliseconds between pages} {--restart : start again from the first page}';
    protected $description = 'Resumable backfill over a whole source feed. Continues from the saved cursor. On demand only.';

    public function handle(HimalayasBackfill $b): int
    {
        $source = Source::where('key', $this->argument('key'))->first();
        if (! $source) { $this->error('Unknown source.'); return self::FAILURE; }
        $r = $b->run($source, (int) $this->option('pages'), (int) $this->option('gap'), (bool) $this->option('restart'));
        $this->line($r['message']);
        $this->table(['pages', 'new', 'merged', 'updated', 'rejected', 'expired skipped', 'seconds', 'finished'], [[$r['pages'], $r['created'], $r['merged'], $r['updated'], $r['rejected'], $r['expired'], $r['seconds'], $r['finished'] ? 'yes' : 'no']]);

        return $r['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
