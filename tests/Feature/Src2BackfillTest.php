<?php

use App\Jobs\RunSourceBackfill;
use App\Livewire\Admin\Sources as AdminSources;
use App\Models\Job;
use App\Models\Source;
use App\Models\SourceJobRecord;
use App\Services\Sources\HimalayasBackfill;
use App\Services\Sources\JobIngestor;
use App\Services\Sources\StaleJobExpirer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function himPage(array $slugs, ?string $next, array $over = []): array
{
    return ['nextCursor' => $next, 'jobs' => array_map(fn ($s) => ($over[$s] ?? []) + [
        'title' => "Role $s", 'companyName' => "Co $s", 'employmentType' => 'Full Time', 'locationRestrictions' => [], 'description' => '<p>x</p>', 'pubDate' => 1796367006,
        'expiryDate' => time() + 86400 * 20, 'applicationLink' => "https://himalayas.app/companies/$s/jobs/x", 'guid' => "https://himalayas.app/companies/$s/jobs/x",
    ], $slugs)];
}
function himSource(): Source
{
    test()->seed(\Database\Seeders\SourceSeeder::class);

    return Source::where('key', 'himalayas')->first();
}

it('walks the feed by cursor, stops at the page cap, saves the cursor and continues from it next run', function () {
    $s = himSource();
    Http::fake(['himalayas.app/jobs/api*' => Http::sequence()
        ->push(himPage(['a', 'b'], 'c1'))->push(himPage(['c', 'd'], 'c2'))->push(himPage(['e', 'f'], 'c3'))->push(himPage(['g'], null))]);
    $r1 = app(HimalayasBackfill::class)->run($s, 2, 0);
    expect($r1['ok'])->toBeTrue()->and($r1['pages'])->toBe(2)->and($r1['created'])->toBe(4)->and($r1['finished'])->toBeFalse()->and($r1['message'])->toContain('cursor saved');
    $s->refresh();
    expect($s->backfill_cursor)->toBe('c2')->and($s->backfill_state)->toBe('in_progress')->and($s->backfill_pages)->toBe(2)->and($s->backfill_added)->toBe(4);
    $this->travel(5)->minutes();
    $r2 = app(HimalayasBackfill::class)->run($s->fresh(), 5, 0);
    expect($r2['pages'])->toBe(2)->and($r2['created'])->toBe(3)->and($r2['finished'])->toBeTrue();
    Http::assertSent(fn ($req) => ($req['cursor'] ?? null) === 'c2');
    $s->refresh();
    expect($s->backfill_state)->toBe('complete')->and($s->backfill_cursor)->toBeNull()->and($s->backfill_added)->toBe(7)->and(Job::count())->toBe(7)
        ->and(DB::table('source_scan_logs')->where('mode', 'backfill')->count())->toBe(2)->and($s->enabled)->toBeFalse();
});

it('skips expired jobs and counts them, and never rewrites the first seen date of a stored job', function () {
    $s = himSource();
    Http::fake(['himalayas.app/jobs/api*' => Http::response(himPage(['a', 'old'], null, ['old' => ['expiryDate' => time() - 60]]))]);
    $r = app(HimalayasBackfill::class)->run($s, 3, 0);
    expect($r['created'])->toBe(1)->and($r['expired'])->toBe(1)->and(Job::where('title', 'Role old')->exists())->toBeFalse()->and($s->fresh()->backfill_expired)->toBe(1);
    $first = Job::first()->first_discovered_at; $seen = SourceJobRecord::first()->first_seen_at;
    $this->travel(3)->days();
    Http::fake(['himalayas.app/jobs/api*' => Http::response(himPage(['a'], null))]);
    app(HimalayasBackfill::class)->run($s->fresh(), 3, 0, true);
    expect(Job::count())->toBe(1)->and(Job::first()->first_discovered_at->equalTo($first))->toBeTrue()->and(SourceJobRecord::first()->first_seen_at->equalTo($seen))->toBeTrue();
});

it('keeps the saved cursor when Himalayas answers 429, and waits', function () {
    $s = himSource();
    Http::fake(['himalayas.app/jobs/api*' => Http::sequence()->push(himPage(['a'], 'c1'))->push([], 429, ['Retry-After' => '300'])]);
    $r = app(HimalayasBackfill::class)->run($s, 5, 0);
    expect($r['ok'])->toBeFalse()->and($r['created'])->toBe(1)->and($s->fresh()->backfill_cursor)->toBe('c1')->and($s->fresh()->retry_after_until->isFuture())->toBeTrue();
    Http::assertSentCount(2);
    expect(app(HimalayasBackfill::class)->run($s->fresh(), 5, 0)['message'])->toContain('asked us to wait');
    Http::assertSentCount(2);
});

it('caps a run at 100 pages whatever is asked, and respects the daily run limit', function () {
    $s = himSource();
    Http::fake(['himalayas.app/jobs/api*' => fn () => Http::response(himPage(['p'.random_int(1, 999999)], 'next'))]);
    $r = app(HimalayasBackfill::class)->run($s, 5000, 0);
    expect($r['pages'])->toBe(HimalayasBackfill::MAX_PAGES_PER_RUN)->and($r['finished'])->toBeFalse();
    foreach (range(1, 4) as $i) { DB::table('source_scan_logs')->insert(['source_id' => $s->id, 'outcome' => 'success', 'started_at' => now()->subHours($i)]); }
    expect(app(HimalayasBackfill::class)->run($s->fresh(), 5, 0)['message'])->toContain('Daily run limit');
});

it('shows backfill progress on the admin page and queues a capped run from the button', function () {
    $s = himSource();
    $s->forceFill(['backfill_state' => 'in_progress', 'backfill_pages' => 12, 'backfill_added' => 230, 'backfill_merged' => 4, 'backfill_expired' => 9, 'backfill_updated_at' => now()])->save();
    Queue::fake();
    Livewire::actingAs(makeUser('super_admin'))->test(AdminSources::class)
        ->assertSeeHtml('data-testid="backfill-progress-himalayas"')->assertSee('12 pages')->assertSee('added 230')->assertSee('expired skipped 9')->assertSeeHtml('wire:poll.10s')
        ->call('backfill', $s->id)->assertSee('Backfill queued');
    Queue::assertPushed(RunSourceBackfill::class, fn ($j) => $j->sourceId === $s->id && $j->pages === 50);
    Livewire::actingAs(makeUser('candidate'))->test(AdminSources::class)->assertForbidden();
});

it('expires a job only when every source record says it expired, never deletes it, and hides it from search with a note on its page', function () {
    $a = himSource(); $b = Source::where('key', 'jobicy')->first();
    $ing = app(JobIngestor::class);
    $base = fn ($ext, $url, $exp) => ['external_id' => $ext, 'title' => "T $ext", 'company_name' => "C $ext", 'location' => 'Worldwide', 'application_url' => $url, 'original_url' => $url, 'raw' => ['expiry' => $exp]];
    $ing->ingest($a, $base('1', 'https://him.test/1', time() - 100));                  // expired at its only source
    $ing->ingest($a, $base('2', 'https://him.test/2', time() + 99999));                // still open
    $ing->ingest($a, $base('3', 'https://him.test/3', time() - 100));                  // expired at Himalayas...
    $ing->ingest($b, ['external_id' => 'j3', 'title' => 'T 3', 'company_name' => 'C 3', 'location' => 'Worldwide', 'application_url' => 'https://jobicy.test/3', 'original_url' => 'https://jobicy.test/3', 'raw' => ['expiry' => null]]);   // ...but Jobicy has no expiry
    $ing->ingest($a, ['external_id' => '4', 'title' => 'T 4', 'company_name' => 'C 4', 'location' => 'Worldwide', 'application_url' => 'https://him.test/4', 'original_url' => 'https://him.test/4']);   // no payload at all
    expect(app(StaleJobExpirer::class)->bySourceExpiry())->toBe(1);
    $gone = Job::where('title', 'T 1')->first();
    expect($gone->status)->toBe('expired')->and($gone->expired_at)->not->toBeNull()->and(Job::count())->toBe(4)->and(Job::where('status', 'active')->count())->toBe(3);
    $u = makeUser();
    $this->actingAs($u)->get('/jobs/'.$gone->id)->assertOk()->assertSee('no longer listed');
    \Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Jobs::class)->set('q', 'T 1')->assertDontSee('T 1</');
    expect(\App\Services\Jobs\JobSearch::query([])->pluck('jobs.id')->all())->not->toContain($gone->id);
});

it('uses a 60 day unseen cutoff by default', function () {
    $s = himSource();
    app(JobIngestor::class)->ingest($s, ['external_id' => '1', 'title' => 'Old', 'company_name' => 'Oldco', 'application_url' => 'https://o.test/1', 'original_url' => 'https://o.test/1']);
    $s->forceFill(['last_success_at' => now()])->save();
    Job::query()->update(['last_seen_at' => now()->subDays(40)]);
    $this->artisan('jobs:expire')->assertExitCode(0);
    expect(Job::first()->status)->toBe('active');
    Job::query()->update(['last_seen_at' => now()->subDays(61)]);
    $this->artisan('jobs:expire')->assertExitCode(0);
    expect(Job::first()->status)->toBe('expired')->and(Job::count())->toBe(1);
});
