<?php

namespace App\Services\Applications;

use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The user's own application tracker. It records what the user did; it never contacts an employer or submits anything. */
class ApplicationTracker
{
    private static function log(Application $a, string $type, ?string $from = null, ?string $to = null, ?string $note = null): void
    {
        DB::table('application_events')->insert(['application_id' => $a->id, 'type' => $type, 'from_stage' => $from, 'to_stage' => $to, 'note' => $note ? mb_substr($note, 0, 500) : null, 'created_at' => now()]);
    }

    private static function stage(string $s): string
    {
        if (! isset(Application::STAGES[$s])) { throw ValidationException::withMessages(['stage' => 'Unknown stage.']); }

        return $s;
    }

    /** Tracks a job for a user. Returns the existing row if the job is already tracked. */
    public static function fromJob(User $user, Job $job, string $stage = 'wishlist', ?int $cvId = null): Application
    {
        \App\Support\Throttle::hit('application', $user->id, 30, 60);
        $stage = self::stage($stage);
        $existing = Application::where('user_id', $user->id)->where('job_id', $job->id)->first();
        if ($existing) { return $existing; }
        $a = Application::create(['user_id' => $user->id, 'job_id' => $job->id, 'cv_id' => $cvId, 'title' => mb_substr($job->title, 0, 190), 'company_name' => mb_substr($job->company_name, 0, 190), 'location' => $job->location ? mb_substr($job->location, 0, 190) : null,
            'url' => self::safeUrl($job->application_url), 'stage' => $stage, 'applied_at' => $stage === 'applied' ? now()->toDateString() : null]);
        self::log($a, 'created', null, $stage);

        return $a;
    }

    /**
     * "Mark as applied": the candidate says they applied. Puts the job in their pipeline at Applied and stamps it as
     * self-reported. Nothing is sent to the employer; the employer's list says the candidate reported it.
     */
    public static function markApplied(User $user, Job $job): Application
    {
        $a = self::fromJob($user, $job, 'applied');
        $a = self::move($a, 'applied');
        if (! $a->marked_applied_at) { $a->forceFill(['marked_applied_at' => now()])->save(); }

        return $a;
    }

    /**
     * Undo "Mark as applied". A row nobody has touched since (still Applied, no notes, interviews or other moves) is
     * withdrawn, or put back where it was if it existed before the mark. A row that has moved on is kept untouched.
     * Returns what happened: 'withdrawn', 'restored' or 'kept'.
     */
    public static function unmarkApplied(User $user, Job $job): string
    {
        $a = Application::where('user_id', $user->id)->where('job_id', $job->id)->first();
        if (! $a || ! $a->marked_applied_at) { return 'kept'; }

        $events = DB::table('application_events')->where('application_id', $a->id)->orderBy('id')->get();
        $untouched = $a->stage === 'applied'
            && blank($a->notes) && blank($a->next_action) && blank($a->cv_id)
            && ! $a->interviews()->exists()
            && $events->every(fn ($e) => in_array($e->type, ['created', 'stage_changed'], true) && ($e->to_stage === 'applied' || $e->type === 'created'));
        if (! $untouched) { return 'kept'; }

        $first = $events->first();
        $createdByMark = $first && $first->type === 'created' && $first->to_stage === 'applied';
        if ($createdByMark) {
            // The stamp stays on a withdrawn row: the employer keeps seeing that this person withdrew what they had marked.
            self::move($a, 'withdrawn', 'Unmarked as applied');

            return 'withdrawn';
        }

        $a->forceFill(['marked_applied_at' => null, 'applied_at' => null])->save();
        self::move($a, 'wishlist', 'Unmarked as applied');

        return 'restored';
    }

    public static function manual(User $user, array $in): Application
    {
        \App\Support\Throttle::hit('application', $user->id, 30, 60);
        $v = validator($in, ['title' => 'required|string|max:190', 'company_name' => 'required|string|max:190', 'location' => 'nullable|string|max:190', 'url' => 'nullable|string|max:500', 'stage' => 'nullable|string'])->validate();
        $stage = self::stage($v['stage'] ?? 'wishlist');
        $a = Application::create(['user_id' => $user->id, 'title' => $v['title'], 'company_name' => $v['company_name'], 'location' => $v['location'] ?? null, 'url' => self::safeUrl($v['url'] ?? null), 'stage' => $stage, 'applied_at' => $stage === 'applied' ? now()->toDateString() : null]);
        self::log($a, 'created', null, $stage);

        return $a;
    }

    public static function move(Application $a, string $stage, ?string $note = null): Application
    {
        $stage = self::stage($stage);
        if ($a->stage === $stage) { return $a; }
        $from = $a->stage;
        $a->stage = $stage;
        if ($stage === 'applied' && ! $a->applied_at) { $a->applied_at = now()->toDateString(); }
        $a->save();
        self::log($a, 'stage_changed', $from, $stage, $note);

        return $a;
    }

    /** Phase P1: record an interview for an application. The user's own record; no employer is contacted. */
    public static function addInterview(Application $a, array $in): \App\Models\ApplicationInterview
    {
        $v = validator($in, [
            'scheduled_at' => 'required|date',
            'kind' => 'required|in:'.implode(',', array_keys(\App\Models\ApplicationInterview::KINDS)),
            'where' => 'nullable|string|max:255',
            'interviewer' => 'nullable|string|max:190',
            'notes' => 'nullable|string|max:2000',
        ])->validate();

        $i = \App\Models\ApplicationInterview::create([
            'application_id' => $a->id, 'user_id' => $a->user_id,
            'scheduled_at' => $v['scheduled_at'], 'kind' => $v['kind'],
            'where' => $v['where'] ?? null, 'interviewer' => $v['interviewer'] ?? null,
            'notes' => $v['notes'] ?? null, 'outcome' => 'pending',
        ]);
        self::log($a, 'interview_added', null, null, $v['scheduled_at'].' '.$v['kind']);

        return $i;
    }

    public static function setInterviewOutcome(\App\Models\ApplicationInterview $i, string $outcome): void
    {
        if (! isset(\App\Models\ApplicationInterview::OUTCOMES[$outcome])) {
            throw ValidationException::withMessages(['outcome' => 'Unknown outcome.']);
        }
        $i->forceFill(['outcome' => $outcome])->save();
        self::log($i->application, 'interview_outcome', null, null, $outcome);
    }

    public static function update(Application $a, array $in): Application
    {
        $v = validator($in, ['notes' => 'nullable|string|max:5000', 'next_action' => 'nullable|string|max:255', 'next_action_at' => 'nullable|date', 'applied_at' => 'nullable|date', 'cv_id' => 'nullable|integer'])->validate();
        // a CV id is only accepted when it belongs to the same user
        if (! empty($v['cv_id'])) {
            $owned = \App\Models\Cv::where('user_id', $a->user_id)->whereKey($v['cv_id'])->exists();
            if (! $owned) { throw ValidationException::withMessages(['cv_id' => 'That CV is not yours.']); }
        }
        $a->fill(array_map(fn ($x) => $x === '' ? null : $x, array_intersect_key($v, array_flip(['notes', 'next_action', 'next_action_at', 'applied_at', 'cv_id']))))->save();
        self::log($a, 'updated');

        return $a;
    }

    public static function archive(Application $a, bool $on = true): void { $a->forceFill(['archived_at' => $on ? now() : null])->save(); self::log($a, 'updated', null, null, $on ? 'archived' : 'restored'); }

    /** Phase M: suggested next step per stage (cadence from today). Null for stages where a follow-up makes no sense. */
    public static function suggest(string $stage): ?array
    {
        $rules = [
            'applied' => ['Follow up on your application', 7],
            'screening' => ['Follow up with the recruiter', 5],
            'interview' => ['Send a thank-you note and follow up', 2],
            'offer' => ['Follow up on the offer', 3],
        ];
        if (! isset($rules[$stage])) { return null; }
        [$action, $days] = $rules[$stage];

        return ['next_action' => $action, 'next_action_at' => now()->addDays($days)->toDateString()];
    }

    /** Phase M: push the next step a week out, keeping the action text. */
    public static function snooze(Application $a): Application
    {
        return self::update($a, ['next_action' => $a->next_action ?: 'Follow up', 'next_action_at' => now()->addDays(7)->toDateString()]);
    }

    /** Only http(s) links are kept, so a stored link can never be a script URL. */
    public static function safeUrl(?string $u): ?string
    {
        $u = trim((string) $u);

        return preg_match('#^https?://#i', $u) && filter_var($u, FILTER_VALIDATE_URL) ? mb_substr($u, 0, 500) : null;
    }
}
