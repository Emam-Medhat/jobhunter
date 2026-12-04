<?php

use App\Livewire\Admin\Merges;
use App\Livewire\Admin\Sources as AdminSources;
use App\Models\Company;
use App\Models\CompanyCareerPage;
use App\Models\Job;
use App\Models\Source;
use App\Models\SourceJobRecord;
use App\Services\Sources\Adapters\GreenhouseAdapter;
use App\Services\Sources\Adapters\LeverAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use App\Services\Sources\MergeReverser;
use App\Services\Sources\SourceDispatcher;
use App\Services\Sources\SourceHttp;
use App\Services\Sources\SourceRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function s2(string $key, array $o = []): Source
{
    return Source::create(array_merge(['key' => $key, 'name' => ucfirst($key), 'status' => 'working', 'enabled' => true, 'min_request_gap_seconds' => 0], $o));
}
function page(Source $s, string $slug, array $o = []): CompanyCareerPage
{
    $c = Company::firstOrCreate(['normalized_name' => strtolower($slug)], ['name' => ucfirst($slug)]);

    return CompanyCareerPage::create(array_merge(['source_id' => $s->id, 'company_id' => $c->id, 'board_slug' => $slug, 'approved' => true, 'enabled' => true], $o));
}
function ghPayload(): array
{
    return ['jobs' => [['id' => 11, 'title' => 'Backend Engineer', 'company_name' => 'Careem', 'absolute_url' => 'https://boards.greenhouse.io/careem/jobs/11', 'location' => ['name' => 'Dubai, UAE'],
        'updated_at' => '2026-11-30T10:00:00Z', 'first_published' => '2026-11-20T10:00:00Z', 'content' => '&lt;p&gt;Hi&lt;/p&gt;', 'departments' => [['name' => 'Eng']]]]];
}
function lvPayload(): array
{
    return [['id' => 'abc-1', 'text' => 'Data Analyst', 'hostedUrl' => 'https://jobs.lever.co/Yassir/abc-1', 'applyUrl' => 'https://jobs.lever.co/Yassir/abc-1/apply', 'createdAt' => 1796037642000,
        'categories' => ['location' => 'Cairo', 'commitment' => 'Full-time', 'team' => 'Data'], 'workplaceType' => 'hybrid', 'country' => 'EG', 'descriptionPlain' => 'Analyse']];
}

it('Greenhouse adapter ingests an approved board with original links', function () {
    Http::fake(['boards-api.greenhouse.io/v1/boards/careem/jobs*' => Http::response(ghPayload())]);
    $s = s2('greenhouse');
    app(SourceRunner::class)->run($s, new GreenhouseAdapter([page($s, 'careem')], 0), true);
    $j = Job::first();
    expect($j->title)->toBe('Backend Engineer')->and($j->description)->toBe('<p>Hi</p>')->and($j->records->first()->external_id)->toBe('careem:11')
        ->and($j->records->first()->original_url)->toBe('https://boards.greenhouse.io/careem/jobs/11');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'content=true'));
});

it('Lever adapter uses the case-sensitive slug and the EU host when set', function () {
    Http::fake(['api.lever.co/v0/postings/Yassir*' => Http::response(lvPayload()), 'api.eu.lever.co/v0/postings/creatio*' => Http::response([])]);
    $s = s2('lever');
    app(SourceRunner::class)->run($s, new LeverAdapter([page($s, 'Yassir'), page($s, 'creatio', ['api_host' => 'api.eu.lever.co'])], 0), true);
    $j = Job::first();
    expect($j->workplace_type)->toBe('hybrid')->and($j->records->first()->application_url)->toBe('https://jobs.lever.co/Yassir/abc-1/apply');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'api.eu.lever.co/v0/postings/creatio'));
});

it('adapters refuse unapproved boards and the dispatcher never builds them', function () {
    Http::fake();
    $s = s2('greenhouse');
    $p = page($s, 'careem', ['approved' => false]);
    app(SourceRunner::class)->run($s, new GreenhouseAdapter([$p], 0), true);
    expect(Job::count())->toBe(0)->and(DB::table('source_scan_logs')->first()->outcome)->toBe('failure');
    Http::assertNothingSent();
    expect(app(SourceDispatcher::class)->adapterFor($s->fresh()))->toBeNull();
    $p->update(['approved' => true]);
    expect(app(SourceDispatcher::class)->adapterFor($s->fresh()))->toBeInstanceOf(GreenhouseAdapter::class);
    $p->update(['enabled' => false]);
    expect(app(SourceDispatcher::class)->adapterFor($s->fresh()))->toBeNull();
});

it('parses Retry-After as seconds and as an HTTP date', function () {
    expect(SourceHttp::retryAfter('120'))->toBe(120)->and(SourceHttp::retryAfter(null))->toBeNull()->and(SourceHttp::retryAfter('garbage'))->toBeNull();
    $d = SourceHttp::retryAfter(gmdate('D, d M Y H:i:s \G\M\T', time() + 300));
    expect($d)->toBeGreaterThan(290)->toBeLessThanOrEqual(300);
});

it('honours HTTP 429 with Retry-After: no retry, no later request until the wait ends', function () {
    Http::fake(['remotive.com/*' => Http::sequence()->push('slow down', 429, ['Retry-After' => '600'])->push(['jobs' => []])]);
    $s = s2('remotive');
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    Http::assertSentCount(1);
    $log = DB::table('source_scan_logs')->first();
    expect($log->outcome)->toBe('rate_limited')->and($log->retry_after_seconds)->toBe(600);
    $s = $s->fresh();
    expect($s->retry_after_until->diffInSeconds(now(), true))->toBeGreaterThan(500)->and($s->last_error)->toContain('429');
    expect(app(SourceDispatcher::class)->isDue($s))->toBeFalse();
    expect(app(SourceRunner::class)->run($s, new RemotiveAdapter(), true))->toBeNull(); // even forced
    Http::assertSentCount(1);
    $s->forceFill(['retry_after_until' => now()->subSecond()])->save();
    app(SourceRunner::class)->run($s->fresh(), new RemotiveAdapter(), true);
    expect($s->fresh()->retry_after_until)->toBeNull();
});

it('429 without Retry-After falls back to a one hour wait', function () {
    Http::fake(['remotive.com/*' => Http::response('x', 429)]);
    $s = s2('remotive');
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    expect(DB::table('source_scan_logs')->first()->retry_after_seconds)->toBe(3600);
});

it('daily cap comes from configuration', function () {
    $s = s2('remoteok', ['max_requests_per_day' => 2, 'poll_interval_minutes' => 5]);
    foreach ([1, 2] as $h) { DB::table('source_scan_logs')->insert(['source_id' => $s->id, 'outcome' => 'success', 'started_at' => now()->subHours($h)]); }
    expect(app(SourceDispatcher::class)->isDue($s->fresh()))->toBeFalse();
    $s->update(['max_requests_per_day' => 3]);
    expect(app(SourceDispatcher::class)->isDue($s->fresh()))->toBeTrue();
});

it('seeds all eleven sources disabled and labels documented vs own limits', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    expect(Source::count())->toBe(11)->and(Source::where('enabled', true)->count())->toBe(0)
        ->and(Source::where('key', 'remotive')->value('limit_basis'))->toBe('documented')
        ->and(Source::where('key', 'remoteok')->value('limit_basis'))->toBe('internal')
        ->and(Source::where('key', 'usajobs')->value('credentials_status'))->toBe('missing');
});

it('separates a merged record without losing data and keeps history', function () {
    Http::fake([
        'remotive.com/*' => Http::response(['jobs' => [['id' => 5, 'url' => 'https://remotive.com/j/5', 'title' => 'PHP Developer', 'company_name' => 'Acme', 'candidate_required_location' => 'Worldwide', 'publication_date' => '2026-11-30T10:00:00', 'salary' => '', 'description' => 'a']]]),
        'remoteok.com/*' => Http::response([['legal' => 'x'], ['id' => '9', 'url' => 'https://remoteok.com/9', 'position' => 'PHP Developer', 'company' => 'Acme', 'location' => 'Worldwide', 'epoch' => 1796037642, 'description' => 'a']]),
    ]);
    app(SourceRunner::class)->run(s2('remotive'), new RemotiveAdapter(), true);
    app(SourceRunner::class)->run(s2('remoteok'), new \App\Services\Sources\Adapters\RemoteOkAdapter(), true);
    $rec = SourceJobRecord::where('external_id', '9')->first();
    $before = $rec->only(['external_id', 'original_url', 'application_url', 'source_id', 'first_seen_at']);
    $admin = makeUser('super_admin');

    $new = app(MergeReverser::class)->separate($rec, $admin->id);
    expect(Job::count())->toBe(2)->and($rec->fresh()->job_id)->toBe($new->id)->and($rec->fresh()->only(array_keys($before)))->toEqual($before)
        ->and($rec->fresh()->separated_at)->not->toBeNull()->and(SourceJobRecord::count())->toBe(2);
    expect(DB::table('duplicate_detection_logs')->where('decision', 'merged')->count())->toBe(1)
        ->and(DB::table('duplicate_detection_logs')->where('decision', 'reversed')->where('decided_by', $admin->id)->count())->toBe(1);
    expect(fn () => app(MergeReverser::class)->separate($rec->fresh()))->toThrow(DomainException::class);

    // a later scan keeps the separated job separate and does not re-merge or duplicate
    app(SourceRunner::class)->run(Source::where('key', 'remoteok')->first(), new \App\Services\Sources\Adapters\RemoteOkAdapter(), true);
    expect(Job::count())->toBe(2)->and(SourceJobRecord::count())->toBe(2)->and($rec->fresh()->job_id)->toBe($new->id);
});

it('admin merges page separates and only staff with jobs.manage may use it', function () {
    Http::fake();
    $a = Job::create(['title' => 'T', 'normalized_title' => 't', 'company_name' => 'C', 'application_url' => 'u', 'fingerprint' => str_repeat('a', 64), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    $s1 = s2('remotive'); $s2 = s2('remoteok');
    $r1 = SourceJobRecord::create(['job_id' => $a->id, 'source_id' => $s1->id, 'external_id' => '1', 'original_url' => 'u1', 'application_url' => 'u1', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $r2 = SourceJobRecord::create(['job_id' => $a->id, 'source_id' => $s2->id, 'external_id' => '2', 'original_url' => 'u2', 'application_url' => 'u2', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    Livewire::actingAs(makeUser('candidate'))->test(Merges::class)->assertForbidden();
    Livewire::actingAs(makeUser('super_admin'))->test(Merges::class)->call('separate', $r2->id)->assertSee('Record separated');
    expect(Job::count())->toBe(2);
});

it('admin sources page shows status, credentials, last success, last error and next run, and enforces enable rules', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    $admin = makeUser('super_admin');
    Source::where('key', 'remotive')->update(['status' => 'working', 'last_success_at' => '2026-12-01 12:00:00', 'last_error' => 'earlier boom']);
    $c = Livewire::actingAs($admin)->test(AdminSources::class)
        ->assertSee('missing')->assertSee('earlier boom')->assertSee('2026-12-01 12:00:00')->assertSee('not scheduled')->assertSee('ours')->assertSee('provider');
    foreach (['usajobs', 'adzuna', 'greenhouse'] as $k) {
        $c->call('toggle', Source::where('key', $k)->value('id'));
        expect(Source::where('key', $k)->value('enabled'))->toBeFalsy();
    }
    $c->call('toggle', Source::where('key', 'remotive')->value('id'))->assertSee('Remotive enabled');
    expect(Source::where('key', 'remotive')->first()->enabled)->toBeTrue();
    $c->call('toggle', Source::where('key', 'remotive')->value('id'));
    expect(Source::where('key', 'remotive')->first()->enabled)->toBeFalse();
    expect(DB::table('audit_logs')->whereIn('action', ['source.enabled', 'source.disabled'])->count())->toBe(2);
    Livewire::actingAs(makeUser('candidate'))->test(AdminSources::class)->assertForbidden();
});

it('greenhouse can be enabled only once a user-approved board exists', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    $gh = Source::where('key', 'greenhouse')->first();
    $gh->update(['status' => 'working']);
    expect($gh->enableBlocker())->toContain('approved');
    page($gh, 'careem');
    expect($gh->fresh()->enableBlocker())->toBeNull();
});

it('stores jobs whose location text is longer than the column instead of failing the row', function () {
    Http::fake(['boards-api.greenhouse.io/*' => Http::response(['jobs' => [['id' => 1, 'title' => 'Engineer', 'company_name' => 'Big Co', 'absolute_url' => 'https://example.com/1', 'location' => ['name' => str_repeat('Dubai, UAE; ', 80)]]]])]);
    $s = s2('greenhouse');
    app(SourceRunner::class)->run($s, new GreenhouseAdapter([page($s, 'bigco')], 0), true);
    expect(Job::count())->toBe(1)->and(strlen(Job::first()->location))->toBeLessThanOrEqual(255)
        ->and(DB::table('source_scan_logs')->first()->failed_count)->toBe(0);
});
