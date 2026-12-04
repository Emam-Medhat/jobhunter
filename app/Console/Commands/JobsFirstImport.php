<?php

namespace App\Console\Commands;

use App\Models\CompanyCareerPage;
use App\Models\Source;
use App\Services\Sources\SourceDispatcher;
use App\Services\Sources\SourceRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The fresh-install path to real jobs.
 *
 * Only keyless public sources run here: Remote OK, Remotive, Jobicy, Himalayas (first 200 jobs, use sources:backfill for the rest), and the user-approved
 * Greenhouse/Lever boards. Every job row comes from a real HTTP fetch that succeeded;
 * nothing is seeded, sampled or faked. The command is on demand only: it schedules
 * nothing, enables no source, and leaves scheduled discovery switched off.
 */
class JobsFirstImport extends Command
{
    protected $signature = 'jobs:first-import
        {--boards=8 : approved Greenhouse/Lever boards to sync, 0 skips them}
        {--gap=5 : seconds between board requests}
        {--skip-aggregators : skip Remote OK and Remotive}
        {--dry-run : show the plan without calling any provider}';

    protected $description = 'Load real jobs into an empty install from the keyless public sources (Remote OK, Remotive, approved Greenhouse/Lever boards)';

    public function handle(SourceRunner $runner, SourceDispatcher $dispatcher): int
    {
        $startedAt = now();

        // Source rows and the plan catalogue must exist even where db:seed was skipped.
        $this->callSilent('db:seed', ['--class' => 'SourceSeeder', '--force' => true]);
        $this->callSilent('db:seed', ['--class' => 'PlanSeeder', '--force' => true]);

        // The user-approved company list: stores rows only, fetches nothing.
        $this->callSilent('boards:import-approved');

        $boardLimit = max(0, (int) $this->option('boards'));
        $slugs = CompanyCareerPage::where('approved', true)->orderBy('id')->limit($boardLimit)->pluck('board_slug')->all();
        $aggregators = $this->option('skip-aggregators') ? [] : ['remoteok', 'remotive', 'jobicy', 'himalayas'];

        if ($this->option('dry-run')) {
            $this->table(['step', 'what would run'], [
                ['aggregators', $aggregators ? implode(', ', $aggregators) : 'skipped'],
                ['boards ('.$boardLimit.' max)', $slugs ? implode(', ', $slugs) : 'none'],
            ]);
            $this->line('Dry run: no provider was called and nothing was written.');

            return self::SUCCESS;
        }

        foreach ($aggregators as $key) {
            $source = Source::where('key', $key)->first();
            $adapter = $source ? $dispatcher->adapterFor($source) : null;
            if (! $source || ! $adapter) {
                $this->warn($key.': no adapter available, skipped');

                continue;
            }
            $this->line('Fetching '.$source->name.'...');
            $logId = $runner->run($source, $adapter, true);
            if ($logId === null) {
                $this->warn($key.': skipped (provider asked us to wait, or another run holds the lock)');
            }
        }

        if ($slugs) {
            $this->line('Syncing '.count($slugs).' approved boards, '.$this->option('gap').'s apart...');
            Artisan::call('boards:sync', ['slugs' => $slugs, '--gap' => (int) $this->option('gap')]);
            $this->output->write(Artisan::output());
        }

        $logs = DB::table('source_scan_logs as l')
            ->join('sources as s', 's.id', '=', 'l.source_id')
            ->where('l.started_at', '>=', $startedAt)
            ->orderBy('l.id')
            ->get(['s.key', 's.name', 'l.outcome', 'l.fetched_count', 'l.created_count', 'l.merged_count', 'l.updated_count', 'l.rejected_count', 'l.failed_count', 'l.error']);

        if ($logs->isEmpty()) {
            $this->error('Nothing ran: no scan log was written.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(
            ['source', 'outcome', 'fetched', 'new', 'merged', 'updated', 'rejected', 'failed', 'error'],
            $logs->map(fn ($l) => [
                $l->name, $l->outcome, $l->fetched_count, $l->created_count, $l->merged_count,
                $l->updated_count, $l->rejected_count, $l->failed_count,
                $l->error ? Str::limit($l->error, 60) : '',
            ])->all()
        );

        // A source is called working only after a real fetch wrote rows. Nothing else promotes it.
        foreach ($logs as $log) {
            if ($log->outcome === 'success' && ($log->created_count + $log->merged_count + $log->updated_count) > 0) {
                Source::where('key', $log->key)->where('status', '!=', 'working')->update(['status' => 'working']);
            }
        }

        $total = DB::table('jobs')->whereNull('deleted_at')->count();
        $created = (int) $logs->sum('created_count');
        $this->info("Jobs in the catalogue now: {$total} (new in this run: {$created}).");

        if ($total === 0) {
            $this->error('No jobs were written. Read the table above, then see INSTALL.md, section "If the import finds nothing".');

            return self::FAILURE;
        }

        $this->line('Next: open /jobs. Scheduled discovery stays off until you enable a source in /admin/sources.');

        return self::SUCCESS;
    }
}
