<?php

namespace App\Services\Sources;

use App\Models\Source;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SourceRunner
{
    public function __construct(private JobIngestor $ingestor) {}

    /** Runs one adapter under a lock. Returns the scan log row id, or null when skipped. */
    public function run(Source $source, SourceAdapter $adapter, bool $force = false, ?int $pageId = null): ?int
    {
        if (! $source->enabled && ! $force) {
            return null;
        }
        if ($source->retry_after_until && $source->retry_after_until->isFuture()) {
            Log::info('source run skipped, provider asked us to wait', ['source' => $source->key, 'until' => $source->retry_after_until]);
            return null;
        }
        $lock = Cache::lock('source-run:'.$source->key, 900);
        if (! $lock->get()) {
            Log::info('source run skipped, lock held', ['source' => $source->key]);
            return null;
        }
        $startedAt = now()->subSecond();
        $cid = (string) Str::uuid();
        $logId = DB::table('source_scan_logs')->insertGetId(['source_id' => $source->id, 'company_career_page_id' => $pageId, 'correlation_id' => $cid, 'outcome' => 'running', 'started_at' => now()]);
        $created = $updated = $merged = $rejected = $failedRows = $fetched = 0;
        try {
            $gap = $source->last_attempt_at ? $source->last_attempt_at->diffInSeconds(now(), true) : null;
            if (! $force && $gap !== null && $gap < $source->min_request_gap_seconds) {
                DB::table('source_scan_logs')->where('id', $logId)->update(['outcome' => 'skipped', 'finished_at' => now()]);
                return $logId;
            }
            $source->forceFill(['last_attempt_at' => now()])->save();

            foreach ($adapter->fetch() as $job) {
                $fetched++;
                try {
                    match ($this->ingestor->ingest($source, $job)) {
                        'created' => $created++, 'merged' => $merged++, default => $updated++,
                    };
                } catch (\InvalidArgumentException $e) {
                    $rejected++;
                    Log::warning('job rejected', ['source' => $source->key, 'correlation_id' => $cid, 'reason' => $e->getMessage()]);
                } catch (\Illuminate\Database\QueryException $e) {
                    $failedRows++;
                    Log::error('job row failed', ['source' => $source->key, 'correlation_id' => $cid, 'error' => substr($e->getMessage(), 0, 300)]);
                }
            }
            DB::table('source_scan_logs')->where('id', $logId)->update(['outcome' => 'success', 'fetched_count' => $fetched, 'created_count' => $created, 'merged_count' => $merged, 'updated_count' => $updated, 'rejected_count' => $rejected, 'failed_count' => $failedRows, 'finished_at' => now()]);
            $source->forceFill(['last_success_at' => now(), 'consecutive_failures' => 0, 'last_error' => null, 'retry_after_until' => null])->save();
            if ($created + $merged + $updated > 0) {
                try { \App\Services\Notifications\ImportAlerts::forRun($startedAt); } catch (\Throwable $e) { Log::error('import alerts failed', ['source' => $source->key, 'error' => substr($e->getMessage(), 0, 300)]); }
            }
        } catch (RateLimitedException $e) {
            $wait = max($e->retryAfterSeconds ?? 0, $e->retryAfterSeconds ? 0 : 3600);
            DB::table('source_scan_logs')->where('id', $logId)->update(['outcome' => 'rate_limited', 'fetched_count' => $fetched, 'created_count' => $created, 'merged_count' => $merged, 'updated_count' => $updated, 'rejected_count' => $rejected, 'failed_count' => $failedRows, 'retry_after_seconds' => $wait, 'error' => $e->getMessage(), 'finished_at' => now()]);
            $source->forceFill(['retry_after_until' => now()->addSeconds($wait), 'last_error' => $e->getMessage()])->save();
        } catch (\Throwable $e) {
            Log::error('source run failed', ['source' => $source->key, 'correlation_id' => $cid, 'error' => substr($e->getMessage(), 0, 300)]);
            DB::table('source_scan_logs')->where('id', $logId)->update(['outcome' => 'failure', 'fetched_count' => $fetched, 'created_count' => $created, 'merged_count' => $merged, 'updated_count' => $updated, 'rejected_count' => $rejected, 'failed_count' => $failedRows, 'error' => substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
            $source->forceFill(['consecutive_failures' => $source->consecutive_failures + 1, 'last_error' => substr($e->getMessage(), 0, 500)])->save();
        } finally {
            $this->recordMetrics($source, $logId);
            $lock->release();
        }

        return $logId;
    }

    private function recordMetrics(Source $source, int $logId): void
    {
        $log = DB::table('source_scan_logs')->find($logId);
        if (! $log || $log->outcome === 'running' || $log->outcome === 'skipped') {
            return;
        }
        $day = now()->toDateString();
        DB::table('source_health_metrics')->insertOrIgnore(['source_id' => $source->id, 'day' => $day, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('source_health_metrics')->where('source_id', $source->id)->where('day', $day)->update([
            'runs' => DB::raw('runs + 1'),
            'successes' => DB::raw('successes + '.($log->outcome === 'success' ? 1 : 0)),
            'failures' => DB::raw('failures + '.($log->outcome === 'failure' ? 1 : 0)),
            'rate_limited' => DB::raw('rate_limited + '.($log->outcome === 'rate_limited' ? 1 : 0)),
            'fetched' => DB::raw('fetched + '.(int) $log->fetched_count),
            'created' => DB::raw('created + '.(int) $log->created_count),
            'rejected' => DB::raw('rejected + '.(int) $log->rejected_count),
            'updated_at' => now(),
        ]);
    }
}
