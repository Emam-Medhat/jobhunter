<?php

use App\Models\Job;
use App\Models\Source;
use App\Services\Sources\Adapters\JoobleAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use App\Services\Sources\Adapters\UsaJobsAdapter;
use App\Services\Sources\SourceDispatcher;
use App\Services\Sources\SourceRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function s3(string $key, array $o = []): Source
{
    return Source::create(array_merge(['key' => $key, 'name' => $key, 'status' => 'working', 'enabled' => true, 'min_request_gap_seconds' => 0], $o));
}

it('USAJOBS adapter sends the key headers and maps results (mocked, format unverified live)', function () {
    Http::fake(['data.usajobs.gov/*' => Http::response(['SearchResult' => ['SearchResultItems' => [['MatchedObjectId' => '777', 'MatchedObjectDescriptor' => [
        'PositionID' => 'X-1', 'PositionTitle' => 'IT Specialist', 'OrganizationName' => 'Dept of Fixtures', 'PositionLocationDisplay' => 'Washington, DC',
        'PositionURI' => 'https://www.usajobs.gov/job/777', 'ApplyURI' => ['https://www.usajobs.gov/job/777/apply'], 'PublicationStartDate' => '2026-11-20',
        'PositionRemuneration' => [['MinimumRange' => '90000', 'MaximumRange' => '120000']], 'UserArea' => ['Details' => ['JobSummary' => 'Summary']]]]]]])]);
    $s = s3('usajobs');
    app(SourceRunner::class)->run($s, new UsaJobsAdapter('fixture-key', 'fixture@example.test'), true);
    $j = Job::first();
    expect($j->title)->toBe('IT Specialist')->and($j->salary_min)->toBe(90000)->and($j->country)->toBe('United States')->and($j->records->first()->original_url)->toBe('https://www.usajobs.gov/job/777');
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization-Key', 'fixture-key') && $r->hasHeader('User-Agent', 'fixture@example.test'));
});

it('Jooble adapter posts to the keyed endpoint and maps results (mocked, format unverified live)', function () {
    Http::fake(['jooble.org/api/*' => Http::sequence()->push(['totalCount' => 1, 'jobs' => [['id' => 5, 'title' => 'Support Agent', 'company' => 'Fixture LLC', 'location' => 'Dubai', 'snippet' => 's', 'link' => 'https://jooble.org/desc/5', 'updated' => '2026-11-30T00:00:00', 'type' => 'Full-time', 'salary' => '']]])->push(['jobs' => []])]);
    app(SourceRunner::class)->run(s3('jooble'), new JoobleAdapter('fixture-key', 'support', 'Dubai', 3), true);
    expect(Job::first()->title)->toBe('Support Agent')->and(Job::first()->records->first()->original_url)->toBe('https://jooble.org/desc/5');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), 'jooble.org/api/fixture-key') && $r['keywords'] === 'support');
});

it('USAJOBS and Jooble adapters refuse to run without credentials and send nothing', function () {
    Http::fake();
    foreach ([['usajobs', new UsaJobsAdapter(null, null)], ['jooble', new JoobleAdapter(null)]] as [$k, $a]) {
        app(SourceRunner::class)->run(s3($k), $a, true);
    }
    Http::assertNothingSent();
    expect(DB::table('source_scan_logs')->where('outcome', 'failure')->count())->toBe(2);
});

it('dispatcher builds USAJOBS and Jooble adapters only when the environment holds credentials', function () {
    $d = app(SourceDispatcher::class);
    config(['services.usajobs.key' => null, 'services.usajobs.email' => null, 'services.jooble.key' => null]);
    expect($d->adapterFor(s3('usajobs')))->toBeNull()->and($d->adapterFor(s3('jooble')))->toBeNull();
    config(['services.usajobs.key' => 'k', 'services.usajobs.email' => 'e@example.test', 'services.jooble.key' => 'k']);
    expect($d->adapterFor(Source::where('key', 'usajobs')->first()))->toBeInstanceOf(UsaJobsAdapter::class)
        ->and($d->adapterFor(Source::where('key', 'jooble')->first()))->toBeInstanceOf(JoobleAdapter::class);
});

it('USAJOBS and Jooble cannot be enabled while credentials are missing or nothing was verified', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    expect(Source::where('key', 'usajobs')->first()->enableBlocker())->toContain('Credentials')
        ->and(Source::where('key', 'jooble')->first()->enableBlocker())->toContain('Credentials');
    Source::where('key', 'jooble')->update(['credentials_status' => 'configured']);
    expect(Source::where('key', 'jooble')->first()->enableBlocker())->toContain('verified');
});

it('records daily source health metrics for success, failure and rate limiting', function () {
    $s = s3('remotive');
    Http::fake(['remotive.com/*' => Http::sequence()
        ->push(['jobs' => [['id' => 1, 'url' => 'https://remotive.com/j/1', 'title' => 'A', 'company_name' => 'B', 'publication_date' => '2026-11-30T10:00:00', 'description' => 'd'], ['id' => 2, 'title' => '', 'company_name' => 'X', 'url' => '']]])
        ->push('boom', 500)->push('boom', 500)->push('boom', 500)->push('boom', 500)
        ->push('slow', 429, ['Retry-After' => '60'])]);
    $r = app(SourceRunner::class);
    $r->run($s, new RemotiveAdapter(), true);
    $r->run($s->fresh(), new RemotiveAdapter(), true);
    $s->fresh()->forceFill(['retry_after_until' => null])->save();
    $r->run($s->fresh(), new RemotiveAdapter(), true);
    $m = DB::table('source_health_metrics')->where('source_id', $s->id)->first();
    expect([$m->runs, $m->successes, $m->failures, $m->rate_limited, $m->fetched, $m->created, $m->rejected])->toBe([3, 1, 1, 1, 2, 1, 1]);
    expect(DB::table('source_health_metrics')->count())->toBe(1);
});
