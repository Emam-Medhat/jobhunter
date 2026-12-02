<?php

namespace App\Services\Admin;

use App\Models\ScheduledTaskRun;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;

/**
 * Records every scheduled command run (finish, failure, skip) so the admin
 * scheduler monitor shows real history, not the routes file alone.
 */
class ScheduledTaskRecorder
{
    public static function finished(ScheduledTaskFinished $e): void
    {
        ScheduledTaskRun::create([
            'command' => $e->task->command,
            'status' => 'finished',
            'started_at' => now()->subMilliseconds((int) ($e->runtime * 1000)),
            'finished_at' => now(),
            'duration_ms' => (int) ($e->runtime * 1000),
            'exit_code' => $e->task->exitCode,
        ]);
    }

    public static function failed(ScheduledTaskFailed $e): void
    {
        ScheduledTaskRun::create([
            'command' => $e->task->command,
            'status' => 'failed',
            'finished_at' => now(),
            'error' => mb_substr($e->exception->getMessage(), 0, 500),
        ]);
    }

    public static function skipped(ScheduledTaskSkipped $e): void
    {
        ScheduledTaskRun::create([
            'command' => $e->task->command,
            'status' => 'skipped',
            'finished_at' => now(),
        ]);
    }
}
