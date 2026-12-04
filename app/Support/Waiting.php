<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * A page that waits for a queued job must never spin forever. After a bounded time
 * we stop polling and say plainly that the background worker has not answered.
 */
class Waiting
{
    public const AFTER_SECONDS = 90;

    /** True when work queued at $since has been waiting longer than the bound. */
    public static function stalled(?CarbonInterface $since, int $seconds = self::AFTER_SECONDS): bool
    {
        return $since !== null && $since->diffInSeconds(now(), false) > $seconds;
    }

    /** Remembers when this key first started waiting, and reports whether the bound passed. Clear it once the work lands. */
    public static function stalledKey(string $key, bool $waiting, int $seconds = self::AFTER_SECONDS): bool
    {
        if (! $waiting) {
            Cache::forget($key);

            return false;
        }
        $since = Cache::add($key, now()->timestamp, 3600) ? now()->timestamp : (int) Cache::get($key, now()->timestamp);

        return now()->timestamp - $since > $seconds;
    }
}
