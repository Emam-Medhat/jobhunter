<?php

namespace App\Livewire\Candidate;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function render()
    {
        $profile = Auth::user()->candidateProfile;

        return view('livewire.candidate.dashboard', [
            'profile' => $profile,
            'completion' => $profile?->calculateCompletion() ?? 0,
        ]);
    }
}
