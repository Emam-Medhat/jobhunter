<?php

namespace App\Livewire\Admin;

use App\Models\Source;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Source monitoring: real per-source run health from source_health_metrics plus current source state. */
#[Layout('layouts.app')]
class SourceHealth extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        $since = now()->subDays(14)->toDateString();
        $metrics = DB::table('source_health_metrics')->where('day', '>=', $since)
            ->groupBy('source_id')
            ->selectRaw('source_id, SUM(runs) runs, SUM(successes) successes, SUM(failures) failures, SUM(rate_limited) rate_limited, SUM(fetched) fetched, SUM(created) created, SUM(rejected) rejected')
            ->get()->keyBy('source_id');

        $sources = Source::orderBy('name')->get()->map(fn ($s) => ['source' => $s, 'm' => $metrics->get($s->id)]);

        return view('livewire.admin.source-health', ['sources' => $sources, 'since' => $since]);
    }
}
