<?php

use App\Livewire\Candidate\Jobs;
use App\Models\Job;
use App\Models\Source;
use App\Services\Sources\Adapters\RemotiveAdapter;
use App\Services\Sources\SourceDispatcher;
use App\Services\Sources\SourceRunner;
use App\Services\Sources\StaleJobExpirer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function rsrc(array $o = []): Source
{
    return Source::create(array_merge(['key' => 'remotive', 'name' => 'Remotive', 'status' => 'working', 'enabled' => true, 'min_request_gap_seconds' => 0, 'max_requests_per_day' => 4, 'attribution_text' => 'Source: Remotive (remotive.com)'], $o));
}
function rpayload(): array
{
    $j = fn ($id, $t, $c) => ['id' => $id, 'url' => "https://remotive.com/j/$id", 'title' => $t, 'company_name' => $c, 'candidate_required_location' => 'Worldwide', 'publication_date' => '2026-11-30T10:00:00', 'salary' => '', 'description' => 'd'];

    return ['jobs' => [$j(1, 'PHP Dev', 'Acme'), $j(2, 'QA Lead', 'Beta'), $j(3, 'PHP Dev', 'Acme'), ['id' => 4, 'title' => '', 'company_name' => 'X', 'url' => '']]];
}
function lastLog(): object { return DB::table('source_scan_logs')->orderByDesc('id')->first(); }

it('reports new, merged, updated and rejected counts per scan, and repeat retrieval is idempotent', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    $s = rsrc();
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    $a = lastLog();
    // job 3 has the same fingerprint as job 1 but a different external id: merged into the same job
    expect([$a->fetched_count, $a->created_count, $a->merged_count, $a->updated_count, $a->rejected_count])->toBe([4, 2, 1, 0, 1]);
    expect(Job::count())->toBe(2)->and(DB::table('source_job_records')->count())->toBe(3);

    app(SourceRunner::class)->run($s->fresh(), new RemotiveAdapter(), true);
    $b = lastLog();
    expect([$b->created_count, $b->merged_count, $b->updated_count, $b->rejected_count])->toBe([0, 0, 3, 1]);
    app(SourceRunner::class)->run($s->fresh(), new RemotiveAdapter(), true);
    expect(Job::count())->toBe(2)->and(DB::table('source_job_records')->count())->toBe(3)
        ->and(DB::table('duplicate_detection_logs')->count())->toBe(3);
});

it('expires only jobs unseen for the cutoff whose sources scanned successfully since', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    $s = rsrc();
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    Job::query()->update(['last_seen_at' => now()->subDays(20)]);

    // source last succeeded just now (after last_seen): both stale jobs expire
    Job::where('title', 'QA Lead')->update(['last_seen_at' => now()->subDays(2)]);
    expect(app(StaleJobExpirer::class)->run(14))->toBe(1);
    expect(Job::where('status', 'expired')->count())->toBe(1)->and(Job::where('title', 'QA Lead')->first()->status)->toBe('active');
});

it('never expires jobs when their source has not scanned successfully since they were last seen', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    $s = rsrc();
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    Job::query()->update(['last_seen_at' => now()->subDays(20)]);
    $s->forceFill(['last_success_at' => now()->subDays(30)])->save();
    expect(app(StaleJobExpirer::class)->run(14))->toBe(0)->and(Job::where('status', 'active')->count())->toBe(2);
});

it('reactivates an expired job when a source lists it again', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    $s = rsrc();
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    Job::query()->update(['last_seen_at' => now()->subDays(20)]);
    app(StaleJobExpirer::class)->run(14);
    expect(Job::where('status', 'expired')->count())->toBe(2);
    app(SourceRunner::class)->run($s->fresh(), new RemotiveAdapter(), true);
    expect(Job::where('status', 'active')->count())->toBe(2)->and(Job::whereNotNull('expired_at')->count())->toBe(0);
});

it('shows attribution and original links to candidates and hides expired jobs', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    app(SourceRunner::class)->run(rsrc(), new RemotiveAdapter(), true);
    Job::where('title', 'QA Lead')->update(['status' => 'expired']);
    Livewire::actingAs(makeUser())->test(Jobs::class)
        ->assertSee('PHP Dev')->assertSee('Source: Remotive (remotive.com)')
        ->assertSee('https://remotive.com/j/1', false)->assertSee('https://remotive.com/j/3', false)
        ->assertSee('View original posting')->assertDontSee('QA Lead');
    $this->actingAs(makeUser())->get('/jobs')->assertOk()->assertSee('rel="noopener noreferrer nofollow"', false);
});

it('requires login for the jobs page', function () {
    $this->get('/jobs')->assertRedirect('/login');
});

it('dispatcher respects enabled flag, status, poll interval and the Remotive daily cap', function () {
    $d = app(SourceDispatcher::class);
    $s = rsrc(['enabled' => false, 'poll_interval_minutes' => 360]);
    expect($d->isDue($s))->toBeFalse();
    $s->update(['enabled' => true]);
    expect($d->isDue($s->fresh()))->toBeTrue();
    $s->update(['status' => 'pending_credentials']);
    expect($d->isDue($s->fresh()))->toBeFalse();
    $s->update(['status' => 'working']);
    $s->forceFill(['last_attempt_at' => now()->subMinutes(359)])->save();
    expect($d->isDue($s->fresh()))->toBeFalse();
    $s->forceFill(['last_attempt_at' => now()->subMinutes(361)])->save();
    expect($d->isDue($s->fresh()))->toBeTrue();
    foreach (range(1, 4) as $i) {
        DB::table('source_scan_logs')->insert(['source_id' => $s->id, 'outcome' => 'success', 'started_at' => now()->subHours($i)]);
    }
    expect($d->isDue($s->fresh()))->toBeFalse();
});

it('dispatch runs only due enabled sources and makes no request for disabled ones', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    rsrc(['enabled' => false]);
    expect(app(SourceDispatcher::class)->dispatch())->toBe([]);
    Http::assertNothingSent();
    Source::where('key', 'remotive')->update(['enabled' => true]);
    expect(app(SourceDispatcher::class)->dispatch())->toBe(['remotive']);
    expect(app(SourceDispatcher::class)->dispatch())->toBe([]);
    Http::assertSentCount(1);
});

it('enforces the minimum request gap between attempts', function () {
    Http::fake(['remotive.com/*' => Http::response(rpayload())]);
    $s = rsrc(['min_request_gap_seconds' => 3600]);
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    app(SourceRunner::class)->run($s->fresh(), new RemotiveAdapter(), false);
    expect(lastLog()->outcome)->toBe('skipped');
    Http::assertSentCount(1);
});
