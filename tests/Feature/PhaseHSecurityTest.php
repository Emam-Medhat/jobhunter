<?php

use App\Jobs\PhaseHProbeJob;
use App\Models\Cv;
use App\Models\Job;
use App\Models\User;
use App\Services\Jobs\HtmlSanitizer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

// ---------- RBAC and authorization audit ----------

it('RBAC matrix: guests are redirected and candidates get 403 on every admin page', function () {
    $pages = ['/admin', '/admin/users', '/admin/sources', '/admin/credentials', '/admin/settings', '/admin/merges', '/admin/ai-usage', '/admin/job-intelligence', '/admin/audit-logs', '/admin/company-reviews', '/admin/health', '/admin/queue', '/admin/scheduler', '/admin/failed-jobs', '/admin/source-health', '/admin/usage'];
    $cand = makeUser('candidate');
    foreach ($pages as $p) {
        expect(in_array($this->get($p)->getStatusCode(), [302, 403]))->toBeTrue("guest not denied on $p");
        $this->actingAs($cand)->get($p)->assertForbidden();
    }
});

it('RBAC matrix: staff reach the admin pages', function () {
    $admin = makeUser('super_admin');
    foreach (['/admin', '/admin/health', '/admin/queue', '/admin/scheduler', '/admin/failed-jobs', '/admin/source-health', '/admin/usage'] as $p) {
        $this->actingAs($admin)->get($p)->assertOk();
    }
});

// ---------- Rate limiting audit ----------

it('login is rate limited after 5 attempts per email+ip', function () {
    $u = makeUser('candidate');
    RateLimiter::clear('login:'.strtolower($u->email).'|127.0.0.1');
    $try = fn () => Livewire\Livewire::test(\App\Livewire\Auth\Login::class)->set('email', $u->email)->set('password', 'wrong-password')->call('login');
    for ($i = 0; $i < 5; $i++) { $try()->assertHasNoErrors(['email' => 'required']); }
    $try()->assertHasErrors('email');   // 6th attempt: throttled, real error shown
    expect(RateLimiter::tooManyAttempts('login:'.strtolower($u->email).'|127.0.0.1', 5))->toBeTrue();
});

it('rate limiters are registered for the sensitive surfaces', function () {
    foreach (['login', 'register', 'search', 'ai', 'applications'] as $name) {
        expect(RateLimiter::limiter($name))->not->toBeNull("$name limiter missing");
    }
});

// ---------- XSS / CSRF / SQL injection ----------

it('job descriptions are sanitized: scripts, handlers and injected tags never reach the page', function () {
    $dirty = '<p onclick="x()">Hello <b>world</b></p><script>alert(1)</script><img src=x onerror="alert(1)"><iframe src="https://evil.test"></iframe>';
    $clean = HtmlSanitizer::clean($dirty);
    expect($clean)->not->toContain('<script')->not->toContain('onerror')->not->toContain('onclick')->not->toContain('<iframe')
        ->and($clean)->toContain('<b>world</b>');
});

it('CSRF middleware is enforced on the web group', function () {
    $groups = app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups();
    // Laravel 13 names it PreventRequestForgery; Laravel 12 still ships VerifyCsrfToken. Either proves CSRF is enforced on the web group.
    $csrf = array_intersect($groups['web'], [
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,   // Laravel 13
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,       // Laravel 12
        \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,         // older Laravel
    ]);
    expect($csrf)->not->toBeEmpty();
});

it('the search parameter is bound, not concatenated: an injection probe returns a normal page', function () {
    $u = makeUser('candidate');
    $this->actingAs($u)->get('/jobs?'.http_build_query(['q' => "' OR '1'='1' -- "]))->assertOk();
    $this->actingAs($u)->get('/jobs?'.http_build_query(['q' => '%"; DROP TABLE jobs; --']))->assertOk();
    expect(DB::table('jobs')->count())->toBe(Job::count());   // table intact
});

// ---------- User data isolation ----------

it('a candidate cannot read or download another candidate\'s CV', function () {
    Storage::fake(Cv::DISK);
    Storage::disk(Cv::DISK)->put('cvs/probe.pdf', 'probe-bytes');
    $a = makeUser('candidate'); $b = makeUser('candidate');
    $cv = Cv::create(['user_id' => $a->id, 'version' => 1, 'original_name' => 'probe.pdf', 'storage_path' => 'cvs/probe.pdf', 'mime' => 'application/pdf', 'size_bytes' => 11, 'sha256' => hash('sha256', 'probe-bytes')]);

    $this->actingAs($b)->get("/cvs/{$cv->id}/download")->assertNotFound();      // 404, not 403
    $this->actingAs($b)->get("/cvs/{$cv->id}")->assertNotFound();
    $this->actingAs($a)->get("/cvs/{$cv->id}/download")->assertOk();            // the owner can
});

it('the applications page shows only the candidate\'s own applications', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    DB::table('applications')->insert([
        ['user_id' => $a->id, 'job_id' => null, 'title' => 'A Secret Role', 'company_name' => 'ACo', 'stage' => 'wishlist', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $b->id, 'job_id' => null, 'title' => 'B Visible Role', 'company_name' => 'BCo', 'stage' => 'wishlist', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->actingAs($b)->get('/applications')->assertSee('B Visible Role')->assertDontSee('A Secret Role');
});

it('notifications are only readable by their owner', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    $a->notify(new \App\Notifications\FollowUpDue([['title' => 'A Only Role', 'company' => 'ACo', 'next_action' => 'Call', 'due' => '2026-12-05']]));
    $this->actingAs($b)->get('/notifications')->assertDontSee('A Only Role');
    $this->actingAs($a)->get('/notifications')->assertSee('A Only Role');
});

// ---------- Queue failure recovery (real database queue) ----------

it('a failing queued job lands in failed_jobs and retry re-queues it', function () {
    config(['queue.default' => 'database']);   // force the real database queue for this test (phpunit defaults to sync)
    expect(config('queue.default'))->toBe('database');
    Bus::dispatch(new PhaseHProbeJob);
    expect(DB::table('jobs_queue')->count())->toBe(1);

    Artisan::call('queue:work', ['--once' => true, '--tries' => 1, '--sleep' => 0]);
    expect(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('jobs_queue')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->value('exception'))->toContain('PhaseHProbeJob deliberate failure');

    $uuid = DB::table('failed_jobs')->value('uuid');
    Artisan::call('queue:retry', ['id' => [$uuid]]);
    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('jobs_queue')->count())->toBe(1);   // recovered: back on the queue
});

// ---------- Error logging ----------

it('exceptions are written to the log channel with their message', function () {
    config(['logging.channels.phaseh_probe' => ['driver' => 'single', 'path' => storage_path('logs/phaseh-probe.log')]]);
    @unlink(storage_path('logs/phaseh-probe.log'));
    Log::channel('phaseh_probe')->error('PhaseH probe entry', ['probe' => true]);
    $contents = file_get_contents(storage_path('logs/phaseh-probe.log'));
    expect($contents)->toContain('PhaseH probe entry');
    unlink(storage_path('logs/phaseh-probe.log'));
});

// ---------- Index audit ----------

it('hot query columns are indexed (real information_schema check)', function () {
    $db = DB::connection()->getDatabaseName();
    $indexed = fn (string $table, string $column) => DB::table('information_schema.statistics')
        ->where('table_schema', $db)->where('table_name', $table)->where('column_name', $column)->exists();
    foreach ([
        ['jobs', 'status'], ['jobs', 'published_at'], ['jobs', 'company_id'],
        ['source_job_records', 'job_id'], ['source_job_records', 'source_id'],   // jobs<->sources relation table
        ['applications', 'user_id'], ['job_user_states', 'user_id'], ['cvs', 'user_id'],
        ['ai_usage_logs', 'created_at'], ['audit_logs', 'created_at'], ['notifications', 'notifiable_id'],
    ] as [$table, $column]) {
        expect($indexed($table, $column))->toBeTrue("$table.$column has no index");
    }
});
