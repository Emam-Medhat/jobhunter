<?php

namespace App\Jobs;

use App\Models\CvOptimization;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Cv\Optimizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class OptimizeCv implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public int $timeout = 120;

    public function __construct(public int $optimizationId) {}

    public function backoff(): array { return [30, 120, 300]; }

    public function handle(): void
    {
        $o = CvOptimization::with(['cv.parsed', 'job'])->find($this->optimizationId);
        if (! $o || in_array($o->status, ['ready', 'failed', 'not_configured', 'approved', 'rejected'], true) || ! $o->cv?->parsed) { return; }
        $o->forceFill(['status' => 'running'])->save();
        try {
            $p = AiManager::provider();
            $o->forceFill(['provider' => $p->name(), 'model' => AiManager::selected() ? AiManager::model($p->name()) : null])->save();
            $res = $p->completeJson(Optimizer::system(), Optimizer::userPrompt($o->cv, $o->job));
            [$changes, $kw] = Optimizer::buildChanges($o->cv, $res['json']);
            $o->forceFill(['status' => 'ready', 'changes' => $changes, 'suggested_keywords' => $kw, 'error' => null])->save();
        } catch (AiException $e) {
            if ($e->retryable() && $this->attempts() < $this->tries) {
                $o->forceFill(['status' => 'queued', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();
                $this->release($e->retryAfter ?? $this->backoff()[min($this->attempts() - 1, 2)]);

                return;
            }
            $o->forceFill(['status' => $e->kind === 'not_configured' ? 'not_configured' : 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();
        } catch (\Throwable) {
            $o->forceFill(['status' => 'failed', 'error' => 'Unexpected error while preparing suggestions.'])->save();
        }
    }
}
