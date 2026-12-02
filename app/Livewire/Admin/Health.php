<?php

namespace App\Livewire\Admin;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** System health: every value is measured live from the real system when the page renders. */
#[Layout('layouts.app')]
class Health extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        $t0 = hrtime(true);
        $dbOk = false;
        try { DB::select('select 1'); $dbOk = true; } catch (\Throwable) { $dbOk = false; }
        $dbMs = (int) ((hrtime(true) - $t0) / 1e6);

        $queueTable = config('queue.connections.database.table', 'jobs_queue');
        $pending = DB::table($queueTable)->whereNull('reserved_at')->count();
        $reserved = DB::table($queueTable)->whereNotNull('reserved_at')->count();
        $failed = DB::table('failed_jobs')->count();

        $lastRun = \App\Models\ScheduledTaskRun::orderByDesc('id')->first();
        $free = @disk_free_space(storage_path());

        return view('livewire.admin.health', [
            'checks' => [
                'database' => ['ok' => $dbOk, 'detail' => $dbOk ? "select 1 answered in {$dbMs} ms" : 'no answer'],
                'queue' => ['ok' => $reserved === 0 || $pending >= 0, 'detail' => config('queue.default')." driver · {$pending} pending, {$reserved} reserved, {$failed} failed"],
                'scheduler' => ['ok' => $lastRun !== null, 'detail' => $lastRun ? "last recorded run {$lastRun->finished_at?->diffForHumans()} ({$lastRun->command}: {$lastRun->status})" : 'no recorded runs yet; cron must call schedule:run'],
                'storage' => ['ok' => $free !== false && $free > 100 * 1024 * 1024, 'detail' => $free === false ? 'unknown' : round($free / 1024 / 1024 / 1024, 2).' GB free on the storage disk'],
            ],
            'env' => [
                'php' => PHP_VERSION, 'laravel' => app()->version(),
                'env' => app()->environment(), 'debug' => config('app.debug') ? 'ON' : 'off',
                'cache' => config('cache.default'), 'session' => config('session.driver'), 'queue_conn' => config('queue.default'),
            ],
        ]);
    }
}
