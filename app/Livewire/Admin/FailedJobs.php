<?php

namespace App\Livewire\Admin;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Failed jobs: list, retry, forget. Retry and forget are audited. */
#[Layout('layouts.app')]
class FailedJobs extends Component
{
    public ?string $message = null;

    public function retry(int $id): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $row = DB::table('failed_jobs')->where('id', $id)->first();
        abort_unless($row, 404);
        Artisan::call('queue:retry', ['id' => [$row->uuid]]);
        AuditLogger::log('queue.failed_retried', null, ['failed_job_id' => $id]);
        $this->message = "Failed job #{$id} was pushed back onto the queue.";
    }

    public function forget(int $id): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $row = DB::table('failed_jobs')->where('id', $id)->first();
        abort_unless($row, 404);
        Artisan::call('queue:forget', ['id' => $row->uuid]);
        AuditLogger::log('queue.failed_forgotten', null, ['failed_job_id' => $id]);
        $this->message = "Failed job #{$id} was deleted from the failed list.";
    }

    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        $jobs = DB::table('failed_jobs')->orderByDesc('id')->limit(50)->get()->map(function ($j) {
            $p = json_decode($j->payload, true);

            return ['id' => $j->id, 'queue' => $j->queue, 'connection' => $j->connection, 'job' => $p['displayName'] ?? '?', 'failed_at' => $j->failed_at, 'exception' => mb_substr((string) $j->exception, 0, 300)];
        });

        return view('livewire.admin.failed-jobs', ['jobs' => $jobs]);
    }
}
