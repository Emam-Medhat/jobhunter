<?php

namespace App\Services\Sources;

use App\Models\Source;
use App\Services\Sources\Adapters\HimalayasAdapter;
use Illuminate\Support\Facades\DB;

/**
 * Resumable walk over the whole Himalayas feed. The cursor is saved after every completed page, so a run that stops
 * (page cap, 429, error, crash) continues from there. Each run has a hard page cap. A job already stored keeps its first-seen date.
 */
class HimalayasBackfill
{
    public const MAX_PAGES_PER_RUN = 100;

    public function __construct(private SourceRunner $runner) {}

    /** @return array{ok:bool,message:string,pages:int,created:int,merged:int,updated:int,rejected:int,expired:int,finished:bool,seconds:float,log_id:?int} */
    public function run(Source $source, int $pages = 50, int $gapMs = 1000, bool $restart = false): array
    {
        $pages = max(1, min($pages, self::MAX_PAGES_PER_RUN));
        $t0 = microtime(true);
        $empty = ['pages' => 0, 'created' => 0, 'merged' => 0, 'updated' => 0, 'rejected' => 0, 'expired' => 0, 'finished' => false, 'seconds' => 0.0, 'log_id' => null];
        if ($source->key !== 'himalayas') { return $empty + ['ok' => false, 'message' => 'Backfill is only built for Himalayas.']; }
        if ($source->retry_after_until?->isFuture()) { return $empty + ['ok' => false, 'message' => 'Himalayas asked us to wait until '.$source->retry_after_until->toDateTimeString().'.']; }
        if ($source->max_requests_per_day && DB::table('source_scan_logs')->where('source_id', $source->id)->whereIn('outcome', ['success', 'failure'])->where('started_at', '>=', now()->subDay())->count() >= $source->max_requests_per_day) {
            return $empty + ['ok' => false, 'message' => 'Daily run limit reached ('.$source->max_requests_per_day.' runs in 24 hours).'];
        }
        if ($restart || $source->backfill_state === 'complete') {
            $source->forceFill(['backfill_cursor' => null, 'backfill_state' => null, 'backfill_pages' => 0, 'backfill_added' => 0, 'backfill_merged' => 0, 'backfill_expired' => 0, 'backfill_started_at' => null])->save();
        }
        DB::table('source_scan_logs')->where('source_id', $source->id)->where('outcome', 'running')->where('started_at', '<', now()->subMinutes(10))->update(['outcome' => 'failure', 'error' => 'Interrupted: the process stopped before it finished.', 'finished_at' => now()]);
        $source->forceFill(['backfill_state' => 'in_progress', 'backfill_started_at' => $source->backfill_started_at ?? now()])->save();

        $adapter = new HimalayasAdapter($pages, $gapMs, $source->backfill_cursor, function (?string $next, int $n, int $expired) use ($source) {
            $source->forceFill(['backfill_cursor' => $next, 'backfill_pages' => $source->backfill_pages + 1, 'backfill_updated_at' => now(), 'backfill_added' => $this->addedSince($source)])->save();
        });
        $logId = $this->runner->run($source, $adapter, true);
        $log = $logId ? DB::table('source_scan_logs')->find($logId) : null;
        if (! $log || $log->outcome === 'skipped') {
            return $empty + ['ok' => false, 'message' => 'Another Himalayas run holds the lock, or the run was skipped.'];
        }
        DB::table('source_scan_logs')->where('id', $logId)->update(['pages_count' => $adapter->pagesFetched, 'expired_count' => $adapter->expiredSkipped, 'mode' => 'backfill']);
        $source->refresh();
        $source->forceFill([
            'backfill_added' => $this->addedSince($source), 'backfill_merged' => $source->backfill_merged + $log->merged_count,
            'backfill_expired' => $source->backfill_expired + $adapter->expiredSkipped,
            'backfill_state' => $adapter->finished ? 'complete' : 'in_progress', 'backfill_cursor' => $adapter->finished ? null : $source->backfill_cursor,
        ])->save();
        if ($log->outcome === 'success' && $log->fetched_count > 0 && $source->status !== 'working') { $source->forceFill(['status' => 'working'])->save(); }

        return ['ok' => $log->outcome === 'success', 'message' => $log->outcome === 'success' ? ($adapter->finished ? 'Backfill complete.' : 'Page cap reached, cursor saved.') : ('Run ended as '.$log->outcome.': '.mb_substr((string) $log->error, 0, 160)),
            'pages' => $adapter->pagesFetched, 'created' => (int) $log->created_count, 'merged' => (int) $log->merged_count, 'updated' => (int) $log->updated_count,
            'rejected' => (int) $log->rejected_count, 'expired' => $adapter->expiredSkipped, 'finished' => $adapter->finished, 'seconds' => round(microtime(true) - $t0, 1), 'log_id' => $logId];
    }

    /** Jobs this source created since the backfill began, counted from the table so an interrupted run loses nothing. */
    private function addedSince(Source $source): int
    {
        return (int) DB::table('jobs')->whereIn('id', DB::table('source_job_records')->where('source_id', $source->id)->select('job_id'))
            ->where('created_at', '>=', $source->backfill_started_at ?? now())->count();
    }
}
