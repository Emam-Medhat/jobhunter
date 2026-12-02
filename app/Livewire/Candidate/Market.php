<?php

namespace App\Livewire\Candidate;

use App\Models\MarketSnapshot;
use App\Services\Market\MarketStats;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Market extends Component
{
    public ?string $message = null;

    /** Admin-only: compute a fresh snapshot now. Reads our own jobs table only; no external calls. */
    public function compute(): void
    {
        abort_unless(Auth::user()?->hasRole('super_admin'), 403);
        $s = MarketStats::snapshot();
        $this->message = "Snapshot #{$s->id} computed from {$s->active_jobs} active jobs.";
    }

    public function render()
    {
        return view('livewire.candidate.market', [
            'snapshot' => MarketStats::latest(),
            'isAdmin' => Auth::user()?->hasRole('super_admin') ?? false,
        ]);
    }
}
