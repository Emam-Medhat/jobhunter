<?php

namespace App\Livewire\Admin;

use App\Services\Analytics\PlatformMetrics;
use App\Support\Dates;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Admin analytics: real counts from the database, cached for a minute at most so a busy admin page does not hammer it. */
#[Layout('layouts.app')]
class Analytics extends Component
{
    public int $days = 14;

    public function updatedDays(): void
    {
        $this->days = max(1, min(90, (int) $this->days));
    }

    public function render()
    {
        $key = 'admin:analytics:'.$this->days;
        $m = Cache::remember($key, now()->addSeconds(60), fn () => (new PlatformMetrics)->all($this->days));

        return view('livewire.admin.analytics', [
            'm' => $m,
            'countedAt' => Dates::format(now(), true),
        ]);
    }
}
