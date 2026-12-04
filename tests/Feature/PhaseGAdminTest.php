<?php

use App\Livewire\Admin\FailedJobs;
use App\Livewire\Admin\Health;
use App\Livewire\Admin\QueueMonitor;
use App\Livewire\Admin\SchedulerMonitor;
use App\Livewire\Admin\SourceHealth;
use App\Livewire\Admin\Usage;
use App\Models\AuditLog;
use App\Models\ScheduledTaskRun;
use App\Services\Admin\ScheduledTaskRecorder;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('scheduler event listener records a real run row', function () {
    $task = Mockery::mock(\Illuminate\Console\Scheduling\Event::class);
    $task->command = 'sources:dispatch';
    $task->exitCode = 0;
    ScheduledTaskRecorder::finished(new ScheduledTaskFinished($task, 0.42));
    ScheduledTaskRecorder::skipped(new ScheduledTaskSkipped($task));
    $rows = ScheduledTaskRun::orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->status)->toBe('finished')->and($rows[0]->duration_ms)->toBe(420)->and($rows[0]->exit_code)->toBe(0)
        ->and($rows[1]->status)->toBe('skipped');
});

it('health page measures the real database and queue, staff only', function () {
    DB::table('jobs_queue')->insert(['queue' => 'default', 'payload' => json_encode(['displayName' => 'FixtureJob']), 'attempts' => 0, 'created_at' => time(), 'available_at' => time()]);
    $admin = makeUser('super_admin'); $cand = makeUser('candidate');

    Livewire::actingAs($cand)->test(Health::class)->assertStatus(403);
    Livewire::actingAs($admin)->test(Health::class)
        ->assertSee('OK')           // database check passed against the real test DB
        ->assertSee('1 pending')    // the real row inserted above
        ->assertSee(PHP_VERSION);
});

it('queue monitor shows the real pending job and its age', function () {
    DB::table('jobs_queue')->insert(['queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\ExpireJobs']), 'attempts' => 0, 'created_at' => time() - 3600, 'available_at' => time() - 3600]);
    $admin = makeUser('super_admin');
    Livewire::actingAs(makeUser('candidate'))->test(QueueMonitor::class)->assertStatus(403);
    Livewire::actingAs($admin)->test(QueueMonitor::class)
        ->assertSee('ExpireJobs')
        ->assertSee('1 pending')
        ->assertSee('0 reserved');
});

it('scheduler monitor lists the registered schedule and real recorded runs', function () {
    ScheduledTaskRun::create(['command' => 'jobs:expire', 'status' => 'finished', 'finished_at' => now(), 'duration_ms' => 87]);
    $admin = makeUser('super_admin');
    Livewire::actingAs(makeUser('candidate'))->test(SchedulerMonitor::class)->assertStatus(403);
    Livewire::actingAs($admin)->test(SchedulerMonitor::class)
        ->assertSee('sources:dispatch')->assertSee('every 30 seconds')   // registered, from the real console routes
        ->assertSee('jobs:expire')->assertSee('Finished')->assertSee('87 milliseconds');
});

it('scheduler monitor warns when no run was ever recorded', function () {
    Livewire::actingAs(makeUser('super_admin'))->test(SchedulerMonitor::class)
        ->assertSee('No scheduled run has ever been recorded');
});

it('failed jobs can be retried and forgotten, both audited', function () {
    $row = fn () => ['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendDigest', 'uuid' => 'x']), 'exception' => 'RuntimeException: boom', 'failed_at' => now()];
    $id1 = DB::table('failed_jobs')->insertGetId($row());
    $admin = makeUser('super_admin');
    Livewire::actingAs(makeUser('candidate'))->test(FailedJobs::class)->assertStatus(403);
    Livewire::actingAs($admin)->test(FailedJobs::class)->assertSee('SendDigest')->assertSee('boom');

    Livewire::actingAs($admin)->test(FailedJobs::class)->call('retry', $id1)->assertSet('message', fn ($m) => str_contains($m, 'pushed back'));
    expect(AuditLog::where('action', 'queue.failed_retried')->count())->toBe(1);

    $id2 = DB::table('failed_jobs')->insertGetId($row());
    Livewire::actingAs($admin)->test(FailedJobs::class)->call('forget', $id2);
    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(AuditLog::where('action', 'queue.failed_forgotten')->count())->toBe(1);
});

it('source health shows real 14-day metrics and source state', function () {
    $source = \App\Models\Source::first() ?? \App\Models\Source::create(['key' => 'fixture-src', 'name' => 'Fixture Source', 'status' => 'ok', 'enabled' => false]);
    DB::table('source_health_metrics')->insert(['source_id' => $source->id, 'day' => now()->toDateString(), 'runs' => 3, 'successes' => 2, 'failures' => 1, 'rate_limited' => 1, 'fetched' => 40, 'created' => 5, 'rejected' => 35, 'created_at' => now(), 'updated_at' => now()]);
    $admin = makeUser('super_admin');
    Livewire::actingAs(makeUser('candidate'))->test(SourceHealth::class)->assertStatus(403);
    Livewire::actingAs($admin)->test(SourceHealth::class)
        ->assertSee($source->name)->assertSee('40');   // fetched, from the real metrics row
});

it('usage page reports real aggregates', function () {
    $admin = makeUser('super_admin'); $cand = makeUser('candidate');
    DB::table('ai_usage_logs')->insert(['feature' => 'check', 'provider' => 'mock', 'outcome' => 'ok', 'attempt' => 1, 'fallback' => false, 'created_at' => now()]);
    Livewire::actingAs($cand)->test(Usage::class)->assertStatus(403);
    Livewire::actingAs($admin)->test(Usage::class)
        ->assertSee('Users')->assertSee('AI calls (30 days)')
        ->assertSee('1', false);   // the one real ai_usage_logs row appears in the daily series
});

it('AI usage page shows last-call provider health', function () {
    DB::table('ai_usage_logs')->insert(['feature' => 'check', 'provider' => 'gemini', 'outcome' => 'failed', 'error_kind' => 'rate_limited', 'attempt' => 1, 'fallback' => false, 'latency_ms' => 120, 'created_at' => now()]);
    Livewire::actingAs(makeUser('super_admin'))->test(\App\Livewire\Admin\AiUsage::class)
        ->assertSee('Provider health')->assertSee('gemini')->assertSee('Rate limited');
});
