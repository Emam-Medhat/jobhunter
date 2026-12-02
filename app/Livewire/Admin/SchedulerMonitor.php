<?php

namespace App\Livewire\Admin;

use App\Models\ScheduledTaskRun;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Scheduler monitoring: the registered schedule (parsed from routes/console.php) against real recorded runs. */
#[Layout('layouts.app')]
class SchedulerMonitor extends Component
{
    /** The schedule registered in routes/console.php. Kept in one place here so the page can diff registered vs recorded. */
    private const REGISTERED = [
        ['command' => 'sources:dispatch', 'cadence' => 'every 30 seconds', 'needs_cron' => true],
        ['command' => 'jobs:expire', 'cadence' => 'daily 03:30', 'needs_cron' => true],
        ['command' => 'notifications:send --kind=daily', 'cadence' => 'daily 08:00', 'needs_cron' => true],
        ['command' => 'notifications:send --kind=weekly', 'cadence' => 'Mondays 08:00', 'needs_cron' => true],
        ['command' => 'notifications:send --kind=followups', 'cadence' => 'daily 07:30', 'needs_cron' => true],
    ];

    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        $rows = collect(self::REGISTERED)->map(function ($r) {
            $last = ScheduledTaskRun::where('command', 'like', '%'.$r['command'].'%')->orderByDesc('id')->first();

            return $r + ['last' => $last, 'failures_7d' => ScheduledTaskRun::where('command', 'like', '%'.$r['command'].'%')->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count()];
        });

        return view('livewire.admin.scheduler-monitor', [
            'rows' => $rows,
            'recent' => ScheduledTaskRun::orderByDesc('id')->limit(20)->get(),
            'anyRuns' => ScheduledTaskRun::exists(),
        ]);
    }
}
