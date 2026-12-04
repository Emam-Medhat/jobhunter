<?php

namespace App\Services\Sources;

use App\Models\Source;
use App\Services\Sources\Adapters\GreenhouseAdapter;
use App\Services\Sources\Adapters\JoobleAdapter;
use App\Services\Sources\Adapters\LeverAdapter;
use App\Services\Sources\Adapters\UsaJobsAdapter;
use App\Services\Sources\Adapters\ArbeitnowAdapter;
use App\Services\Sources\Adapters\RemoteOkAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use Illuminate\Support\Facades\DB;

class SourceDispatcher
{
    public function __construct(private SourceRunner $runner) {}

    public function adapterFor(Source $s): ?SourceAdapter
    {
        return match ($s->key) {
            'remotive' => new RemotiveAdapter(),
            'arbeitnow' => new ArbeitnowAdapter(),
            'remoteok' => new RemoteOkAdapter(),
            'jobicy' => new \App\Services\Sources\Adapters\JobicyAdapter(),
            'himalayas' => new \App\Services\Sources\Adapters\HimalayasAdapter(),
            'greenhouse' => ($p = $this->boards($s)) ? new GreenhouseAdapter($p) : null,
            'lever' => ($p = $this->boards($s)) ? new LeverAdapter($p) : null,
            'usajobs' => UsaJobsAdapter::configured() ? new UsaJobsAdapter(SourceCredentials::get('usajobs', 'key'), SourceCredentials::get('usajobs', 'email')) : null,
            'jooble' => JoobleAdapter::configured() ? new JoobleAdapter(SourceCredentials::get('jooble', 'key')) : null,
            default => null,
        };
    }

    /** Only boards the user approved AND an admin enabled. */
    private function boards(Source $s): array
    {
        return $s->careerPages()->where('approved', true)->where('enabled', true)->get()->all();
    }

    public function isDue(Source $s): bool
    {
        if (! $s->enabled || $s->status !== 'working') {
            return false;
        }
        if ($s->last_attempt_at && $s->last_attempt_at->gt(now()->subMinutes($s->poll_interval_minutes))) {
            return false;
        }
        if ($s->retry_after_until && $s->retry_after_until->isFuture()) {
            return false;
        }
        if ($s->max_requests_per_day) {
            $today = DB::table('source_scan_logs')->where('source_id', $s->id)->whereIn('outcome', ['success', 'failure'])
                ->where('started_at', '>=', now()->subDay())->count();
            if ($today >= $s->max_requests_per_day) {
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
