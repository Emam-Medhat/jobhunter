<?php

namespace App\Jobs;

use App\Models\Cv;
use App\Models\CvParsed;
use App\Services\Cv\CvParser;
use App\Services\Cv\TextExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Extracts text and parses it. One run per CV at a time. Failure text never includes CV content. */
class ProcessCv implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 90;
    public int $uniqueFor = 300;

    public function __construct(public int $cvId) {}

    public function uniqueId(): string { return 'cv-'.$this->cvId; }

    public function handle(): void
    {
        $cv = Cv::find($this->cvId);
        if (! $cv) { return; }
        try {
            $text = TextExtractor::extract($cv);
            $cv->forceFill(['extracted_text' => $text, 'extraction_status' => 'ok', 'extraction_error' => null])->save();
            // A user's manual corrections are never overwritten by a re-parse.
            $existing = CvParsed::where('cv_id', $cv->id)->first();
            if (! $existing?->user_corrected) {
                CvParsed::updateOrCreate(['cv_id' => $cv->id], ['data' => CvParser::parse($text), 'parser_version' => CvParser::VERSION]);
            }
        } catch (Throwable $e) {
            $msg = $e instanceof \RuntimeException ? $e->getMessage() : 'The file could not be processed.';
            $cv->forceFill(['extraction_status' => 'failed', 'extraction_error' => mb_substr($msg, 0, 250)])->save();
        }
    }
}
