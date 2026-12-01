<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Matching\MatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Recomputes one user's matches. One run per user at a time; no AI is called. */
class RecomputeMatches implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;
    public int $uniqueFor = 600;

    public function __construct(public int $userId) {}

    public function uniqueId(): string { return 'matches-'.$this->userId; }

    public function handle(): void
    {
        if ($u = User::find($this->userId)) { MatchService::recompute($u); }
    }
}
