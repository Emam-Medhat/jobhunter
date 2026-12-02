<?php

namespace App\Services\Sources;

use Illuminate\Support\Facades\DB;

/**
 * Reliability figures for one source, computed from source_scan_logs (real recorded runs only).
 * Runs counted: success, failure, rate_limited. Skipped and still-running rows are ignored.
 * A source is only called "reliable" or "unreliable" once it has MIN_RUNS counted runs in the window; below that the verdict is "insufficient data".
 * MIN_RUNS, the 30-day window and the 90% / 60% bands are our own choices, not an industry standard.
 */
class SourceReliability
{
    public const MIN_RUNS = 20;
    public const WINDOW_DAYS = 30;

    public static function for(int $sourceId, $now = null): array
    {
        $now = $now ?? now();
        $logs = DB::table('source_scan_logs')->where('source_id', $sourceId)->whereIn('outcome', ['success', 'failure', 'rate_limited'])
            ->where('started_at', '>=', $now->copy()->subDays(self::WINDOW_DAYS))->orderByDesc('started_at')->orderByDesc('id')
            ->get(['outcome', 'started_at', 'finished_at']);
        $runs = $logs->count();
        $ok = $logs->where('outcome', 'success')->count();
        $fail = $logs->where('outcome', 'failure')->count();
        $rl = $logs->where('outcome', 'rate_limited')->count();
        $consecutive = 0;
        foreach ($logs as $l) { if ($l->outcome === 'success') { break; } $consecutive++; }
        $lat = $logs->filter(fn ($l) => $l->finished_at)->map(fn ($l) => max(0, strtotime($l->finished_at) - strtotime($l->started_at)))->sort()->values();
        $n = $lat->count();
        $median = $n ? (float) ($n % 2 ? $lat[intdiv($n, 2)] : ($lat[$n / 2 - 1] + $lat[$n / 2]) / 2) : null;
        $p95 = $n ? $lat[min($n - 1, (int) ceil(0.95 * $n) - 1)] : null;
        $lastSuccess = DB::table('source_scan_logs')->where('source_id', $sourceId)->where('outcome', 'success')->max('finished_at');
        $rate = $runs ? round(100 * $ok / $runs, 1) : null;
        $verdict = $runs < self::MIN_RUNS ? 'insufficient data' : ($rate >= 90 && $consecutive < 3 ? 'reliable' : ($rate >= 60 ? 'degraded' : 'unreliable'));

        return ['runs' => $runs, 'success' => $ok, 'failure' => $fail, 'rate_limited' => $rl, 'success_rate' => $rate, 'failure_rate' => $runs ? round(100 * $fail / $runs, 1) : null,
            'consecutive_failures' => $consecutive, 'last_success_at' => $lastSuccess, 'latency_median_s' => $median, 'latency_p95_s' => $p95, 'verdict' => $verdict, 'min_runs' => self::MIN_RUNS];
    }
}
