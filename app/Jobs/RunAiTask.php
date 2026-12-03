<?php

namespace App\Jobs;

use App\Models\AiResult;
use App\Models\Job;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Ai\Features\AiFeatures;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One AI feature run. Retries only rate limits and transient errors. Credits are charged only when a valid answer is saved. Never logs CV content. */
class RunAiTask implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public int $timeout = 150;

    public function __construct(public int $resultId) {}

    public function backoff(): array { return [30, 120, 300]; }

    public function handle(): void
    {
        $r = AiResult::with('cv.parsed')->find($this->resultId);
        if (! $r || in_array($r->status, ['ok', 'failed', 'not_configured'], true) || ! $r->cv?->parsed) { return; }
        $r->forceFill(['status' => 'running', 'attempts' => $r->attempts + 1])->save();
        try {
            $cv = $r->cv->parsed->data;
            $job = $r->job_id ? Job::find($r->job_id) : null;
            $ids = (array) ($r->meta['job_ids'] ?? []);
            $jobs = [];
            if ($r->feature === 'rerank') {
                $score = \App\Models\JobMatch::where('user_id', $r->user_id)->whereIn('job_id', $ids)->pluck('score', 'job_id');
                foreach (Job::whereIn('id', $ids)->get() as $j) { $jobs[] = ['job_id' => $j->id, 'title' => $j->title, 'company' => $j->company_name, 'location' => $j->location, 'rule_score' => $score[$j->id] ?? null, 'description' => mb_substr(\App\Services\Matching\Text::clean((string) $j->description), 0, 500)]; }
            }
            $res = AiManager::complete($r->feature, $r->user_id, AiFeatures::system($r->feature), AiFeatures::user($r->feature, $cv, $job, (string) ($r->meta['extra'] ?? ''), $jobs));
            $valid = AiFeatures::validate($r->feature, $res['json'], $cv, $job, $ids);
            if (! $valid) { throw new AiException('invalid_output', 'The AI answer did not match the expected format.'); }
            AiCredits::completeAndCharge($r, ['result' => $valid, 'provider' => $res['provider'], 'model' => $res['model'], 'tokens_in' => $res['tokens_in'] ?? null, 'tokens_out' => $res['tokens_out'] ?? null,
                'est_cost_usd' => AiManager::estimateCost($res['provider'], $res['tokens_in'] ?? null, $res['tokens_out'] ?? null)]);
        } catch (AiException $e) {
            if ($e->retryable() && $this->attempts() < $this->tries) {
                $r->forceFill(['status' => 'queued', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();
                $this->release($e->retryAfter ?? $this->backoff()[min($this->attempts() - 1, 2)]);

                return;
            }
            $r->forceFill(['status' => $e->kind === 'not_configured' ? 'not_configured' : 'failed', 'error' => mb_substr($e->getMessage(), 0, 250), 'completed_at' => now()])->save();
        } catch (\Throwable) {
            $r->forceFill(['status' => 'failed', 'error' => 'Unexpected error while running the AI request.', 'completed_at' => now()])->save();
        }
    }
}
