<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Services\Sources\SourceDispatcher;
use App\Services\Sources\SourceRunner;
use Illuminate\Console\Command;

class SourcesRun extends Command
{
    protected $signature = 'sources:run {key} {--force : run even if the source is disabled} {--limit=0}';
    protected $description = 'Run one source adapter once';

    public function handle(SourceRunner $runner, SourceDispatcher $dispatcher): int
    {
        $source = Source::where('key', $this->argument('key'))->firstOrFail();
        // One registry: the same map the scheduler uses, so a new adapter never has to be wired twice.
        $adapter = $dispatcher->adapterFor($source);
        if (! $adapter) {
            $this->error('No adapter implemented for '.$source->key);
            return self::FAILURE;
        }
        $id = $runner->run($source, $adapter, (bool) $this->option('force'));
        $log = $id ? \DB::table('source_scan_logs')->find($id) : null;
        $this->line($log ? json_encode($log) : 'skipped (disabled or locked)');

        return $log && $log->outcome === 'success' ? self::SUCCESS : self::FAILURE;
    }
}
