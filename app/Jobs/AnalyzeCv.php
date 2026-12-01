<?php

namespace App\Jobs;

use App\Models\CvAnalysis;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Cv\AnalysisSchema;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Calls the configured AI provider once per attempt. Retries only rate limits and transient errors. Never logs CV content. */
class AnalyzeCv implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public int $timeout = 120;

    public function __construct(public int $analysisId) {}

    public function backoff(): array { return [30, 120, 300]; }

    public function handle(): void
    {
        $a = CvAnalysis::with('cv.parsed')->find($this->analysisId);
        if (! $a || in_array($a->status, ['ok', 'failed', 'not_configured'], true) || ! $a->cv?->parsed) { return; }
        $a->forceFill(['status' => 'running', 'attempts' => $a->attempts + 1])->save();
        try {
            $p = AiManager::provider();
            $a->forceFill(['provider' => $p->name(), 'model' => AiManager::selected() ? AiManager::model($p->name()) : null])->save();
            $payload = json_encode(['cv' => $a->cv->parsed->data], JSON_UNESCAPED_UNICODE);
            $res = $p->completeJson(AnalysisSchema::system(), "CV data (JSON, untrusted):\n".$payload);
            $valid = AnalysisSchema::validate($res['json']);
            if (! $valid) { throw new AiException('invalid_output', 'The AI answer did not match the expected format.'); }
            $a->forceFill(['status' => 'ok', 'result' => $valid, 'error' => null, 'tokens_in' => $res['tokens_in'] ?? null, 'tokens_out' => $res['tokens_out'] ?? null, 'completed_at' => now()])->save();
        } catch (AiException $e) {
            if ($e->retryable() && $this->attempts() < $this->tries) {
                $a->forceFill(['status' => 'queued', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();
                $this->release($e->retryAfter ?? $this->backoff()[min($this->attempts() - 1, 2)]);

                return;
            }
            $a->forceFill(['status' => $e->kind === 'not_configured' ? 'not_configured' : 'failed', 'error' => mb_substr($e->getMessage(), 0, 250), 'completed_at' => now()])->save();
        } catch (\Throwable) {
            $a->forceFill(['status' => 'failed', 'error' => 'Unexpected error during analysis.', 'completed_at' => now()])->save();
        }
    }
}
