<?php

namespace App\Services\Notifications;

use App\Models\Application;
use App\Models\JobMatch;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Notifications\FollowUpDue;
use App\Notifications\MatchesDigest;

/** Builds and sends the user-facing notifications. Sends nothing when there is nothing new. */
class NotificationCenter
{
    /** Active users whose preferences (or the defaults, when no row exists yet) opt into this kind. */
    private static function recipients(string $column, $wanted): \Illuminate\Database\Eloquent\Collection
    {
        $excluded = NotificationPreference::query()->where($column, '!=', $wanted)->pluck('user_id');

        return User::where('status', 'active')->whereNotIn('id', $excluded)->get();
    }

    /** @return int users notified */
    public static function sendDigests(string $frequency, int $maxPerUser = 5): int
    {
        abort_unless(in_array($frequency, ['daily', 'weekly'], true), 422);
        $sent = 0;
        self::recipients('matches_digest', $frequency)->each(function (User $u) use ($frequency, $maxPerUser, &$sent) {
            $p = NotificationPreference::for($u);
            $since = $p->digest_last_sent_at ?? now()->subDays($frequency === 'daily' ? 1 : 7);
            $matches = JobMatch::where('user_id', $u->id)->where('computed_at', '>', $since)
                ->with('job:id,title,company_name,status')->orderByDesc('score')->limit($maxPerUser)->get()
                ->filter(fn ($m) => $m->job?->status === 'active')
                ->map(fn ($m) => ['title' => $m->job->title, 'company' => $m->job->company_name, 'score' => $m->score, 'url' => url('/jobs/'.$m->job_id)])->values()->all();
            if (! $matches) { $p->forceFill(['digest_last_sent_at' => now()])->save(); return; }
            $u->notify(new MatchesDigest($matches, $frequency));
            $p->forceFill(['digest_last_sent_at' => now()])->save();
            $sent++;
        });

        return $sent;
    }

    /** @return int users notified */
    public static function sendFollowUps(): int
    {
        $sent = 0;
        self::recipients('followup_reminders', 1)->each(function (User $u) use (&$sent) {
            $p = NotificationPreference::for($u);
            $items = Application::where('user_id', $u->id)->whereNull('archived_at')
                ->whereNotNull('next_action_at')->where('next_action_at', '<=', now()->toDateString())
                ->whereNotIn('stage', ['hired', 'rejected', 'withdrawn'])
                ->orderBy('next_action_at')->limit(10)->get()
                ->map(fn ($a) => ['title' => $a->title, 'company' => $a->company_name, 'next_action' => $a->next_action ?: 'Follow up', 'due' => $a->next_action_at->toDateString()])->all();
            if (! $items) { return; }
            $u->notify(new FollowUpDue($items));
            $sent++;
        });

        return $sent;
    }
}
