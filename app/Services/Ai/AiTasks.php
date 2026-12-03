<?php

namespace App\Services\Ai;

use App\Jobs\RunAiTask;
use App\Models\AiResult;
use App\Models\Cv;
use App\Models\Job;
use App\Models\JobMatch;
use App\Models\User;
use App\Services\Ai\Features\AiFeatures;
use App\Services\Cv\AnalysisService;
use Illuminate\Validation\ValidationException;

/** Starts AI features safely: reuse stored answers, enforce the daily limit and credits before any provider call, then queue. */
class AiTasks
{
    public const NEEDS_JOB = ['ats_ai', 'skills_gap', 'interview_prep', 'application_assist'];
    public const RERANK_MAX = 15;

    public static function defaultCv(User $user): ?Cv
    {
        return Cv::where('user_id', $user->id)->whereHas('parsed')->with('parsed')->orderByDesc('is_default')->orderByDesc('id')->first();
    }

    public static function hash(string $feature, Cv $cv, ?Job $job, string $extra, array $jobIds): string
    {
        return hash('sha256', implode('|', [$feature, AiFeatures::VERSION, json_encode($cv->parsed->data), $job?->id, $job ? md5((string) $job->description) : '', $extra, implode(',', $jobIds)]));
    }

    /** Current stored answer for this exact input, if any. */
    public static function existing(User $user, string $feature, ?Cv $cv, ?Job $job = null, string $extra = '', array $jobIds = []): ?AiResult
    {
        if (! $cv?->parsed) { return null; }

        return AiResult::where('user_id', $user->id)->where('feature', $feature)->where('input_hash', self::hash($feature, $cv, $job, $extra, $jobIds))->whereIn('status', ['ok', 'queued', 'running'])->latest('id')->first();
    }

    public static function request(User $user, string $feature, Cv $cv, ?Job $job = null, string $extra = ''): AiResult
    {
        abort_unless(isset(AiFeatures::LABELS[$feature]), 404);
        abort_unless($cv->user_id === $user->id, 404);
        if (! $cv->parsed) { throw ValidationException::withMessages(['ai' => 'This CV has no readable content yet.']); }
        $jobIds = [];
        if ($feature === 'rerank') {
            $jobIds = JobMatch::where('job_matches.user_id', $user->id)->join('jobs', 'jobs.id', '=', 'job_matches.job_id')->where('jobs.status', 'active')
                ->orderByDesc('job_matches.score')->orderBy('jobs.id')->limit(self::RERANK_MAX)->pluck('jobs.id')->map(fn ($i) => (int) $i)->all();
            if (count($jobIds) < 2) { throw ValidationException::withMessages(['ai' => 'You need at least 2 matched jobs to rerank.']); }
        } elseif (! $job) {
            throw ValidationException::withMessages(['ai' => 'Choose a job first.']);
        }
        $extra = mb_substr(trim($extra), 0, 500);
        if ($hit = self::existing($user, $feature, $cv, $job, $extra, $jobIds)) { return $hit; }   // same input: reuse, no new request, no charge

        $today = AiResult::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->whereIn('status', ['queued', 'running', 'ok', 'failed'])->count();
        if ($today >= AnalysisService::dailyLimit()) { throw ValidationException::withMessages(['ai' => 'Daily AI limit reached ('.AnalysisService::dailyLimit().'). Try again tomorrow.']); }
        if (! \App\Services\Billing\Billing::allows($user, $feature)) { throw ValidationException::withMessages(['ai' => 'Your plan does not include this feature.']); }
        if (! AiCredits::canAfford($user->id, $feature)) { throw ValidationException::withMessages(['ai' => 'Not enough AI credits for this request.']); }
        $base = ['user_id' => $user->id, 'feature' => $feature, 'cv_id' => $cv->id, 'job_id' => $job?->id, 'input_hash' => self::hash($feature, $cv, $job, $extra, $jobIds), 'meta' => ['extra' => $extra, 'job_ids' => $jobIds]];
        if (! AiManager::configured()) { return AiResult::create($base + ['status' => 'not_configured', 'error' => 'AI is not set up on this server yet.']); }
        $r = AiResult::create($base + ['status' => 'queued']);
        RunAiTask::dispatch($r->id);

        return $r;
    }
}
