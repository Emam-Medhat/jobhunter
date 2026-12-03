<?php

namespace App\Services\Cv;

use App\Jobs\AnalyzeCv;
use App\Models\Cv;
use App\Models\CvAnalysis;
use App\Services\Ai\AiManager;
use App\Services\Settings;
use Illuminate\Validation\ValidationException;

class AnalysisService
{
    public static function dailyLimit(): int { return (int) Settings::get('ai.daily_limit_per_user', 5); }

    /** Hash of what the analysis is about: the current (corrected) CV data and the prompt version. */
    public static function inputHash(Cv $cv): string
    {
        return hash('sha256', json_encode($cv->parsed?->data ?? []).'|'.AnalysisSchema::PROMPT_VERSION);
    }

    /** Starts an analysis unless an identical one already exists or is running. Returns the analysis to show. */
    public static function request(Cv $cv): CvAnalysis
    {
        if (! $cv->parsed) { throw ValidationException::withMessages(['analysis' => 'This CV has no readable content to analyse yet.']); }
        $hash = self::inputHash($cv);
        $existing = CvAnalysis::where('cv_id', $cv->id)->where('input_hash', $hash)->whereIn('status', ['queued', 'running', 'ok'])->latest('id')->first();
        if ($existing) { return $existing; }   // no duplicate or repeated paid request
        $today = CvAnalysis::where('user_id', $cv->user_id)->where('created_at', '>=', now()->startOfDay())->whereIn('status', ['queued', 'running', 'ok', 'failed'])->count();
        if ($today >= self::dailyLimit()) {
            throw ValidationException::withMessages(['analysis' => 'Daily analysis limit reached ('.self::dailyLimit().'). Try again tomorrow.']);
        }
        if (! AiManager::configured()) {
            return CvAnalysis::create(['cv_id' => $cv->id, 'user_id' => $cv->user_id, 'status' => 'not_configured', 'input_hash' => $hash, 'error' => 'AI analysis is not set up on this server yet.']);
        }
        $a = CvAnalysis::create(['cv_id' => $cv->id, 'user_id' => $cv->user_id, 'status' => 'queued', 'input_hash' => $hash]);
        AnalyzeCv::dispatch($a->id);

        return $a;
    }
}
