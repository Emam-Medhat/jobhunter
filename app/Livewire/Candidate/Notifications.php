<?php

namespace App\Livewire\Candidate;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Notifications extends Component
{
    public function markAllRead(): void { Auth::user()->visibleNotifications()->whereNull('read_at')->update(['read_at' => now()]); }

    public function render()
    {
        return view('livewire.candidate.notifications', ['rows' => Auth::user()->visibleNotifications()->paginate(25)]);
    }
}
