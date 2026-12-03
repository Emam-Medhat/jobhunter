<?php

namespace App\Livewire\Admin;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Queue monitoring: reads the real queue tables. */
#[Layout('layouts.app')]
class QueueMonitor extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        $table = config('queue.connections.database.table', 'jobs_queue');
        $pending = DB::table($table)->whereNull('reserved_at')->orderBy('id')->limit(25)->get()
            ->map(function ($j) {
                $p = json_decode($j->payload, true);

                return ['id' => $j->id, 'queue' => $j->queue, 'job' => $p['displayName'] ?? '?', 'attempts' => $j->attempts, 'age' => now()->diffForHumans(\Carbon\Carbon::createFromTimestamp($j->created_at), true)];
            });
        $oldest = DB::table($table)->whereNull('reserved_at')->min('created_at');
        $batches = DB::table('job_batches')->orderByDesc('created_at')->limit(10)->get();

        return view('livewire.admin.queue-monitor', [
            'pendingCount' => DB::table($table)->whereNull('reserved_at')->count(),
            'reservedCount' => DB::table($table)->whereNotNull('reserved_at')->count(),
            'failedCount' => DB::table('failed_jobs')->count(),
            'pending' => $pending,
            'oldestAge' => $oldest ? now()->diffForHumans(\Carbon\Carbon::createFromTimestamp($oldest)) : null,
            'batches' => $batches,
        ]);
    }
}
