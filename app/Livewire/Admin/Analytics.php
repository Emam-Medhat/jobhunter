<?php

namespace App\Livewire\Admin;

use App\Services\Analytics\PlatformMetrics;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Admin analytics: real counts from the database, no estimates. */
#[Layout('layouts.app')]
class Analytics extends Component
{
    public function render()
    {
        return view('livewire.admin.analytics', ['m' => (new PlatformMetrics)->all()]);
    }
}
