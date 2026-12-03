<?php

namespace App\Console\Commands;

use App\Models\CompanyCareerPage;
use App\Services\Sources\Adapters\GreenhouseAdapter;
use App\Services\Sources\Adapters\LeverAdapter;
use App\Services\Sources\SourceRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BoardsSync extends Command
{
    protected $signature = 'boards:sync {slugs* : board slugs to sync, in order} {--gap=5 : seconds between boards}';
    protected $description = 'Monitored sync of specific APPROVED boards, one request each, one scan log per board. Stops at the first 429.';

    public function handle(SourceRunner $runner): int
    {
        $gap = (int) $this->option('gap');
        foreach ($this->argument('slugs') as $i => $slug) {
            $page = CompanyCareerPage::with(['company', 'source'])->where('board_slug', $slug)->first();
            if (! $page || ! $page->approved) {
                $this->error("{$slug}: not approved or unknown, skipped");
                continue;
            }
            if ($i > 0 && $gap > 0) { sleep($gap); }
            $adapter = $page->source->key === 'greenhouse' ? new GreenhouseAdapter([$page], 0) : new LeverAdapter([$page], 0);
            $id = $runner->run($page->source, $adapter, true, $page->id);
            $log = $id ? DB::table('source_scan_logs')->find($id) : null;
            if (! $log) { $this->error("{$slug}: not run (lock or provider wait)"); return self::FAILURE; }
            if ($log->outcome === 'success') { $page->forceFill(['enabled' => true])->save(); }
            $this->line(sprintf('%-15s %-12s fetched=%d new=%d merged=%d updated=%d rejected=%d failed=%d%s', $slug, $log->outcome, $log->fetched_count, $log->created_count, $log->merged_count, $log->updated_count, $log->rejected_count, $log->failed_count, $log->error ? ' error='.substr($log->error, 0, 120) : ''));
            if ($log->outcome === 'rate_limited') { $this->error('Provider asked us to wait. Stopping.'); return self::FAILURE; }
        }

        return self::SUCCESS;
    }
}
