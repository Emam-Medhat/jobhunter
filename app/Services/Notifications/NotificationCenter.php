<?php

namespace App\Services\Notifications;

use App\Models\Application;
use App\Models\JobMatch;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Notifications\FollowUpDue;
use App\Notifications\MatchesDigest;
use App\Notifications\SavedSearchAlert;
use App\Notifications\CompanyWatchAlert;
use App\Models\CompanyWatch;
use App\Models\SavedSearch;
use App\Services\Jobs\JobSearch;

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
    /** Reminds users about interviews they recorded in the next $hours, once each. */
    public static function sendInterviewReminders(int $hours = 24): int
    {
        $sent = 0;
        self::recipients('followup_reminders', 1)->each(function (User $u) use (&$sent, $hours) {
            $rows = \App\Models\ApplicationInterview::where('user_id', $u->id)
                ->whereNull('reminded_at')
                ->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', 'pending'))
                ->whereBetween('scheduled_at', [now(), now()->addHours($hours)])
                ->with('application')->orderBy('scheduled_at')->limit(10)->get();
            if ($rows->isEmpty()) { return; }
            $items = $rows->map(fn ($r) => [
                'title' => $r->application?->title ?? 'Interview',
                'company' => $r->application?->company_name ?? '',
                'when' => \App\Support\Dates::format($r->scheduled_at),
                'type' => \App\Models\ApplicationInterview::KINDS[$r->kind] ?? $r->kind,
                'where' => (string) $r->where,
            ])->all();
            $u->notify(new \App\Notifications\InterviewSoon($items));
            \App\Models\ApplicationInterview::whereIn('id', $rows->pluck('id'))->update(['reminded_at' => now()]);
            $sent++;
        });

        return $sent;
    }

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
            $stale = Application::where('user_id', $u->id)->whereNull('archived_at')
                ->whereNull('next_action_at')
                ->whereIn('stage', ['applied', 'screening', 'interview', 'offer'])
                ->where('updated_at', '<=', now()->subDays(7))
                ->orderBy('updated_at')->limit(5)->get()
                ->map(fn ($a) => ['title' => $a->title, 'company' => $a->company_name, 'stage' => \App\Models\Application::STAGES[$a->stage] ?? $a->stage, 'days' => (int) $a->updated_at->diffInDays(now())])->all();
            if (! $items && ! $stale) { return; }
            $u->notify(new FollowUpDue($items, $stale));
            $sent++;
        });

        return $sent;
    }

    /**
     * Phase L: alert each saved search (of the given frequency) about jobs created since its last alert.
     * Watermark: last_sent_at, falling back to the search's own creation time. Sends nothing when nothing new matches.
     *
     * @return int searches alerted
     */
    public static function sendSavedSearchAlerts(string $frequency, int $maxPerSearch = 5): int
    {
        abort_unless(in_array($frequency, ['daily', 'weekly'], true), 422);
        $sent = 0;
        SavedSearch::where('frequency', $frequency)->with('user')->chunk(100, function ($rows) use ($maxPerSearch, &$sent) {
            foreach ($rows as $search) {
                $u = $search->user;
                if (! $u || $u->status !== 'active') { continue; }
                $since = $search->last_sent_at ?? $search->created_at;
                $jobs = JobSearch::query($search->filters ?? [])
                    ->where('jobs.created_at', '>', $since)
                    ->limit($maxPerSearch)->get()
                    ->map(fn ($j) => ['title' => $j->title, 'company' => $j->company_name, 'url' => url('/jobs/'.$j->id)])->values()->all();
                if (! $jobs) { $search->forceFill(['last_sent_at' => now()])->save(); continue; }
                $u->notify(new SavedSearchAlert($search, $jobs));
                $search->forceFill(['last_sent_at' => now()])->save();
                $sent++;
            }
        });

        return $sent;
    }

    /**
     * Phase N: one alert per user listing new jobs at their watched companies.
     * Watermark per watch row (last_sent_at, falls back to when the watch was created). Nothing new -> no notification.
     *
     * @return int users alerted
     */
    public static function sendCompanyWatchAlerts(int $maxPerUser = 10): int
    {
        $sent = 0;
        CompanyWatch::with(['user', 'company'])->orderBy('user_id')->chunk(200, function ($rows) use ($maxPerUser, &$sent) {
            foreach ($rows->groupBy('user_id') as $userId => $watches) {
                $u = $watches->first()->user;
                if (! $u || $u->status !== 'active') { continue; }
                $jobs = [];
                foreach ($watches as $w) {
                    if (! $w->company) { continue; }
                    $new = $w->company->jobs()->where('status', 'active')
                        ->where('jobs.created_at', '>', $w->last_sent_at ?? $w->created_at)
                        ->orderByDesc('jobs.created_at')->limit(5)->get();
                    foreach ($new as $j) { $jobs[] = ['company' => $w->company->name, 'title' => $j->title, 'url' => url('/jobs/'.$j->id)]; }
                    $w->forceFill(['last_sent_at' => now()])->save();
                }
                if (! $jobs) { continue; }
                $u->notify(new CompanyWatchAlert(array_slice($jobs, 0, $maxPerUser)));
                $sent++;
            }
        });

        return $sent;
    }
}
