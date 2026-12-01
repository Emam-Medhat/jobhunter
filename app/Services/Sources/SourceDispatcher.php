<?php

namespace App\Services\Sources;

use App\Models\Source;
use App\Services\Sources\Adapters\RemoteOkAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use Illuminate\Support\Facades\DB;

class SourceDispatcher
{
    /** Hard per-source daily request caps taken from provider terms. */
    public const DAILY_CAPS = ['remotive' => 4];

    public function __construct(private SourceRunner $runner) {}

    public function adapterFor(Source $s): ?SourceAdapter
    {
        return match ($s->key) {
            'remotive' => new RemotiveAdapter(),
            'remoteok' => new RemoteOkAdapter(),
            default => null,
        };
    }

    public function isDue(Source $s): bool
    {
        if (! $s->enabled || $s->status !== 'working') {
            return false;
        }
        if ($s->last_attempt_at && $s->last_attempt_at->gt(now()->subMinutes($s->poll_interval_minutes))) {
            return false;
        }
        if (isset(self::DAILY_CAPS[$s->key])) {
            $today = DB::table('source_scan_logs')->where('source_id', $s->id)->whereIn('outcome', ['success', 'failure'])
                ->where('started_at', '>=', now()->subDay())->count();
            if ($today >= self::DAILY_CAPS[$s->key]) {
                return false;
            }
        }

        return true;
    }

    /** @return string[] keys that were run */
    public function dispatch(): array
    {
        $ran = [];
        foreach (Source::where('enabled', true)->get() as $s) {
            $adapter = $this->adapterFor($s);
            if ($adapter && $this->isDue($s) && $this->runner->run($s, $adapter) !== null) {
                $ran[] = $s->key;
            }
        }

        return $ran;
    }
}
