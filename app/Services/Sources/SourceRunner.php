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
    public function run(Source $source, SourceAdapter $adapter, bool $force = false): ?int
    {
        if (! $source->enabled && ! $force) {
            return null;
        }
        $lock = Cache::lock('source-run:'.$source->key, 900);
        if (! $lock->get()) {
            Log::info('source run skipped, lock held', ['source' => $source->key]);
            return null;
        }
        $cid = (string) Str::uuid();
        $logId = DB::table('source_scan_logs')->insertGetId(['source_id' => $source->id, 'correlation_id' => $cid, 'outcome' => 'running', 'started_at' => now()]);
        $created = $updated = $merged = $rejected = $fetched = 0;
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
                }
            }
            DB::table('source_scan_logs')->where('id', $logId)->update(['outcome' => 'success', 'fetched_count' => $fetched, 'created_count' => $created, 'merged_count' => $merged, 'updated_count' => $updated, 'rejected_count' => $rejected, 'finished_at' => now()]);
            $source->forceFill(['last_success_at' => now(), 'consecutive_failures' => 0])->save();
        } catch (\Throwable $e) {
            Log::error('source run failed', ['source' => $source->key, 'correlation_id' => $cid, 'error' => substr($e->getMessage(), 0, 300)]);
            DB::table('source_scan_logs')->where('id', $logId)->update(['outcome' => 'failure', 'fetched_count' => $fetched, 'created_count' => $created, 'merged_count' => $merged, 'updated_count' => $updated, 'rejected_count' => $rejected, 'error' => substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
            $source->forceFill(['consecutive_failures' => $source->consecutive_failures + 1])->save();
        } finally {
            $lock->release();
        }

        return $logId;
    }
}
