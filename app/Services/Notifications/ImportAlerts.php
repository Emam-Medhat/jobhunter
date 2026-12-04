<?php

namespace App\Services\Notifications;

use App\Models\SavedSearch;
use App\Notifications\SavedSearchMatches;
use App\Services\Jobs\JobSearch;
use Carbon\CarbonInterface;

/** After an import run: tell each saved search's owner how many jobs the run added or refreshed that match. */
class ImportAlerts
{
    public const COOLDOWN_HOURS = 24;

    /** @return array{searches:int,notified:int,zero:int,cooldown:int,opted_out:int} */
    public static function forRun(CarbonInterface $since): array
    {
        $r = ['searches' => 0, 'notified' => 0, 'zero' => 0, 'cooldown' => 0, 'opted_out' => 0];
        SavedSearch::with('user')->orderBy('id')->chunkById(100, function ($rows) use ($since, &$r) {
            foreach ($rows as $s) {
                $u = $s->user;
                if (! $u || $u->status !== 'active') { continue; }
                $r['searches']++;
                if ($s->last_import_alert_at && $s->last_import_alert_at->gt(now()->subHours(self::COOLDOWN_HOURS))) { $r['cooldown']++; continue; }
                if (! \App\Models\NotificationPreference::for($u)->saved_search_matches) { $r['opted_out']++; continue; }
                $count = JobSearch::query($s->filters ?? [])
                    ->where(fn ($q) => $q->where('jobs.created_at', '>=', $since)->orWhere('jobs.updated_at', '>=', $since))->count();
                if ($count === 0) { $r['zero']++; continue; }
                $u->notify(new SavedSearchMatches($s, $count));
                $s->forceFill(['last_import_alert_at' => now()])->save();
                $r['notified']++;
            }
        });

        return $r;
    }
}
