<?php

namespace App\Services\Matching;

use App\Jobs\RecomputeMatches;
use App\Models\Job;
use App\Models\JobMatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MatchService
{
    /** Above this many active jobs we pre-filter with the FULLTEXT index instead of scoring all of them. */
    public const FULL_SCAN_LIMIT = 20000;
    public const PREFILTER_LIMIT = 5000;

    /** Up to this many jobs to score, we do it inside the request: it takes a fraction of a second per hundred jobs and needs no queue worker. */
    public static int $syncLimit = 3000;

    /** Score now when the work is small, otherwise hand it to the queue. Returns 'ready' | 'queued' | 'needs_cv'. */
    public static function refresh(User $user): string
    {
        $c = Candidate::for($user);
        if (! $c) { JobMatch::where('user_id', $user->id)->delete(); return 'needs_cv'; }
        $hash = $c->hash(Weights::get());
        $fresh = JobMatch::where('user_id', $user->id)->where('input_hash', $hash)->exists();
        $work = $fresh ? self::pending($user->id)->count() : Job::where('status', 'active')->count();
        if ($work === 0) { return 'ready'; }
        if ($work <= self::$syncLimit) { self::recompute($user); return 'ready'; }
        RecomputeMatches::dispatch($user->id);

        return $fresh ? 'ready' : 'queued';
    }

    /** Same as refresh() but a scoring failure never breaks the save that triggered it; the next page visit retries. */
    public static function refreshQuietly(User $user): void
    {
        try { self::refresh($user); } catch (\Throwable $e) { report($e); }
    }

    /** Match status for the page: ready | computing | needs_cv. Starts a background run when matches are missing or stale. */
    public static function ensureFresh(User $user): string
    {
        $r = self::refresh($user);

        return $r === 'queued' ? 'computing' : $r;
    }

    public static function recompute(User $user): int
    {
        $c = Candidate::for($user);
        if (! $c) { JobMatch::where('user_id', $user->id)->delete(); return 0; }
        $w = Weights::get(); $hash = $c->hash($w);
        $same = JobMatch::where('user_id', $user->id)->where('input_hash', $hash)->exists();
        $q = Job::query()->where('status', 'active');
        if ($same) { $q = self::pending($user->id); }   // unchanged candidate: only new or updated jobs
        elseif ($q->count() > self::FULL_SCAN_LIMIT) { $q = self::prefilter($q, $c); }
        $now = now(); $n = 0;
        $q->select(['jobs.id', 'jobs.title', 'jobs.description', 'jobs.country', 'jobs.workplace_type', 'jobs.employment_type', 'jobs.salary_max', 'jobs.salary_currency', 'jobs.city', 'jobs.salary_period', 'jobs.salary_max_usd_year', 'jobs.remote_eligibility', 'jobs.updated_at'])->chunkById(500, function ($jobs) use ($c, $w, $hash, $user, $now, &$n) {
            $rows = [];
            foreach ($jobs as $job) {
                $r = MatchEngine::score($c, $job, $w);
                $rows[] = ['user_id' => $user->id, 'job_id' => $job->id, 'cv_id' => $c->cvId, 'score' => $r['score'], 'components' => json_encode($r['components']),
                    'matching_skills' => json_encode($r['matching_skills']), 'missing_skills' => json_encode($r['missing_skills']), 'strengths' => json_encode($r['strengths']),
                    'weaknesses' => json_encode($r['weaknesses']), 'explanation' => $r['explanation'], 'input_hash' => $hash, 'match_version' => MatchEngine::VERSION, 'gate' => json_encode($r['gate']), 'job_updated_at' => $job->updated_at, 'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('job_matches')->upsert($rows, ['user_id', 'job_id'], ['cv_id', 'score', 'components', 'matching_skills', 'missing_skills', 'strengths', 'weaknesses', 'explanation', 'input_hash', 'match_version', 'gate', 'job_updated_at', 'computed_at', 'updated_at']);
            $n += count($rows);
        }, 'jobs.id', 'id');
        // Rows for jobs that are no longer active, or left over from an older candidate state, are removed.
        JobMatch::where('user_id', $user->id)->where('input_hash', '!=', $hash)->delete();
        DB::table('job_matches')->where('user_id', $user->id)->whereNotIn('job_id', fn ($s) => $s->select('id')->from('jobs')->where('status', 'active'))->delete();

        return $n;
    }

    /** Active jobs that have no stored match for this user yet, or changed since their match was computed. */
    private static function pending(int $userId)
    {
        return Job::query()->where('jobs.status', 'active')
            ->leftJoin('job_matches as m', fn ($j) => $j->on('m.job_id', '=', 'jobs.id')->where('m.user_id', $userId))
            ->where(fn ($w) => $w->whereNull('m.id')->orWhereColumn('jobs.updated_at', '>', 'm.job_updated_at'));
    }

    /** Candidate pool for very large job tables, via the FULLTEXT index (title+description) on the candidate's skills and titles. */
    private static function prefilter($q, Candidate $c)
    {
        $terms = array_slice(array_unique(array_merge(array_keys($c->skills), array_merge(...array_map([Text::class, 'tokens'], $c->titles ?: [''])))), 0, 40);
        $terms = array_values(array_filter(array_map(fn ($t) => preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $t), $terms), fn ($t) => mb_strlen($t) >= 3));
        if (! $terms) { return $q->limit(self::PREFILTER_LIMIT); }
        $boolean = implode(' ', $terms);
        $ids = DB::table('jobs')->where('status', 'active')->whereRaw('MATCH(title, description) AGAINST (? IN BOOLEAN MODE)', [$boolean])->limit(self::PREFILTER_LIMIT)->pluck('id');

        return $q->whereIn('id', $ids);
    }
}
