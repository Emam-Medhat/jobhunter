<?php

use App\Livewire\Admin\Sources as AdminSources;
use App\Models\Job;
use App\Models\Source;
use App\Models\SourceJobRecord;
use App\Services\Sources\Adapters\HimalayasAdapter;
use App\Services\Sources\Adapters\JobicyAdapter;
use App\Services\Sources\JobIngestor;
use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function jobicyBody(array $jobs, ?string $next = null): array
{
    return ['apiVersion' => '2.4.1', 'success' => true, 'hasMore' => (bool) $next, 'nextCursor' => $next, 'jobs' => $jobs];
}
function jobicyJob(int $id, string $title = 'Backend Engineer', string $company = 'Acme Inc', string $geo = 'Anywhere'): array
{
    return ['id' => $id, 'url' => "https://jobicy.com/jobs/$id-slug", 'jobTitle' => $title, 'companyName' => $company, 'jobType' => ['Full-Time'], 'jobGeo' => $geo,
        'jobDescription' => '<p>PHP and Laravel</p>', 'pubDate' => '2026-12-04T05:38:50+00:00', 'salaryMin' => 90000, 'salaryMax' => 120000, 'salaryCurrency' => 'EUR', 'salaryPeriod' => 'yearly'];
}
function himJob(string $slug, string $title = 'Backend Engineer', string $company = 'Acme', array $o = []): array
{
    return $o + ['title' => $title, 'companyName' => $company, 'employmentType' => 'Full Time', 'locationRestrictions' => [], 'description' => '<p>Go</p>', 'pubDate' => 1796367006,
        'expiryDate' => time() + 86400 * 20, 'applicationLink' => "https://himalayas.app/companies/$slug/jobs/x", 'guid' => "https://himalayas.app/companies/$slug/jobs/x", 'minSalary' => null, 'maxSalary' => null, 'currency' => null, 'salaryPeriod' => 'annual'];
}
function src1Source(string $key): Source
{
    test()->seed(\Database\Seeders\SourceSeeder::class);

    return Source::where('key', $key)->firstOrFail();
}

it('seeds Jobicy and Himalayas disabled with attribution and the terms page', function () {
    $j = src1Source('jobicy'); $h = src1Source('himalayas');
    expect($j->enabled)->toBeFalse()->and($j->attribution_text)->toBe('Source: Jobicy (jobicy.com)')->and($j->terms_url)->toContain('jobicy.com')
        ->and($h->enabled)->toBeFalse()->and($h->attribution_text)->toBe('Source: Himalayas (himalayas.app)')->and($h->redistributable)->toBeFalse()
        ->and(Source::where('key', 'jobicy')->value('redistributable'))->toBeTruthy();
    expect($j->enableBlocker())->not->toBeNull();   // no real fetch yet, so it cannot be scheduled
});

it('ingests Jobicy through pages, keeps the Jobicy listing URL as apply link, and is idempotent', function () {
    $s = src1Source('jobicy');
    $page1 = jobicyBody([jobicyJob(1), jobicyJob(2, 'Data Engineer')], 'cur2'); $page2 = jobicyBody([jobicyJob(3, 'Designer', 'Zed')]);
    Http::fake(['jobicy.com/api/jobs*' => Http::sequence()->push($page1)->push($page2)->push($page1)->push($page2)]);
    $id = app(SourceRunner::class)->run($s, new JobicyAdapter(gapMs: 0), true);
    $log = DB::table('source_scan_logs')->find($id);
    expect($log->outcome)->toBe('success')->and($log->fetched_count)->toBe(3)->and($log->created_count)->toBe(3);
    $r = SourceJobRecord::where('source_id', $s->id)->where('external_id', '1')->first();
    expect($r->original_url)->toBe('https://jobicy.com/jobs/1-slug')->and($r->job->application_url)->toBe('https://jobicy.com/jobs/1-slug')
        ->and($r->first_seen_at)->not->toBeNull()->and($r->canonical_url)->toBe('jobicy.com/jobs/1-slug')->and($r->job->salary_min)->toBe(90000);
    $log2 = DB::table('source_scan_logs')->find(app(SourceRunner::class)->run($s->fresh(), new JobicyAdapter(gapMs: 0), true));
    expect($log2->created_count)->toBe(0)->and($log2->updated_count)->toBe(3)->and(Job::count())->toBe(3)->and(SourceJobRecord::count())->toBe(3);
});

it('records a 429 from Jobicy as rate limited and does not retry', function () {
    $s = src1Source('jobicy');
    Http::fake(['jobicy.com/api/jobs*' => Http::response([], 429, ['Retry-After' => '120'])]);
    $log = DB::table('source_scan_logs')->find(app(SourceRunner::class)->run($s, new JobicyAdapter(gapMs: 0), true));
    expect($log->outcome)->toBe('rate_limited')->and($s->fresh()->retry_after_until->isFuture())->toBeTrue();
    Http::assertSentCount(1);
});

it('ingests Himalayas with the supplied applicationLink, drops expired jobs and marks the job not redistributable', function () {
    $s = src1Source('himalayas');
    Http::fake(['himalayas.app/jobs/api*' => Http::response(['jobs' => [
        himJob('acme', 'Backend Engineer', 'Acme', ['locationRestrictions' => ['Egypt', 'UAE'], 'minSalary' => 50000, 'maxSalary' => 70000, 'currency' => 'USD']),
        himJob('old', 'Old Role', 'Old Co', ['expiryDate' => time() - 3600]),
        himJob('hourly', 'Hourly Role', 'Hr Co', ['minSalary' => 20, 'maxSalary' => 30, 'currency' => 'USD', 'salaryPeriod' => 'hourly']),
    ], 'nextCursor' => null])]);
    $log = DB::table('source_scan_logs')->find(app(SourceRunner::class)->run($s, new HimalayasAdapter(gapMs: 0), true));
    expect($log->fetched_count)->toBe(2)->and($log->created_count)->toBe(2);
    $job = Job::where('company_name', 'Acme')->first();
    expect($job->application_url)->toBe('https://himalayas.app/companies/acme/jobs/x')->and($job->location)->toBe('Egypt, UAE')->and($job->salary_min)->toBe(50000)
        ->and(Job::where('company_name', 'Hr Co')->first()->salary_min)->toBeNull()->and(Job::where('company_name', 'Old Co')->exists())->toBeFalse();
});

it('does not serve a Himalayas-only job through the personal API, but does serve one another feed also carries', function () {
    $him = src1Source('himalayas'); $jb = Source::where('key', 'jobicy')->first();
    $ing = app(JobIngestor::class);
    $base = ['title' => 'Only Himalayas', 'company_name' => 'HCo', 'location' => 'Worldwide', 'application_url' => 'https://himalayas.app/a/1', 'original_url' => 'https://himalayas.app/a/1'];
    $ing->ingest($him, $base + ['external_id' => 'h1']);
    $jobId = Job::first()->id;
    $u = makeUser();
    \Laravel\Sanctum\Sanctum::actingAs($u, ['*']);
    $this->getJson('/api/jobs/'.$jobId)->assertNotFound();
    $ing->ingest($jb, ['external_id' => 'j1', 'application_url' => 'https://jobicy.com/jobs/9', 'original_url' => 'https://jobicy.com/jobs/9'] + $base);
    $this->getJson('/api/jobs/'.$jobId)->assertOk();
});

it('shows one job when two feeds carry it, keeps the earlier first seen date and records both sources', function () {
    $a = src1Source('jobicy'); $b = Source::where('key', 'himalayas')->first();
    $ing = app(JobIngestor::class);
    $r1 = $ing->ingest($a, ['external_id' => 'j1', 'title' => 'Senior PHP Developer (m/f/d)', 'company_name' => 'Acme, Inc.', 'location' => 'Anywhere', 'description' => 'first', 'application_url' => 'https://jobicy.com/jobs/1', 'original_url' => 'https://jobicy.com/jobs/1']);
    $first = Job::first()->first_discovered_at;
    $this->travel(2)->days();
    $r2 = $ing->ingest($b, ['external_id' => 'h1', 'title' => 'Senior PHP Developer', 'company_name' => 'ACME', 'location' => 'Worldwide', 'description' => 'second', 'application_url' => 'https://himalayas.app/x/1', 'original_url' => 'https://himalayas.app/x/1']);
    expect($r1)->toBe('created')->and($r2)->toBe('merged')->and(Job::count())->toBe(1)->and(SourceJobRecord::count())->toBe(2);
    $job = Job::first();
    expect($job->first_discovered_at->equalTo($first))->toBeTrue()->and($job->description)->toBe('first')->and($job->application_url)->toBe('https://jobicy.com/jobs/1')
        ->and(SourceJobRecord::where('job_id', $job->id)->pluck('source_id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all())
        ->and(DB::table('duplicate_detection_logs')->where('decision', 'merged')->count())->toBe(1);
});

it('does not merge different places, and matches the same canonical URL even when the title differs', function () {
    $a = src1Source('jobicy'); $b = Source::where('key', 'himalayas')->first();
    $ing = app(JobIngestor::class);
    $ing->ingest($a, ['external_id' => '1', 'title' => 'Sales Manager', 'company_name' => 'Acme', 'location' => 'Cairo, Egypt', 'application_url' => 'https://x.test/a', 'original_url' => 'https://x.test/a']);
    expect($ing->ingest($b, ['external_id' => '2', 'title' => 'Sales Manager', 'company_name' => 'Acme', 'location' => 'Dubai, UAE', 'application_url' => 'https://x.test/b', 'original_url' => 'https://x.test/b']))->toBe('created');
    expect($ing->ingest($b, ['external_id' => '3', 'title' => 'Totally Different Title', 'company_name' => 'Acme', 'location' => 'Riyadh', 'application_url' => 'https://www.X.test/a/?utm_source=feed#top', 'original_url' => 'https://www.X.test/a/?utm_source=feed#top']))->toBe('merged')
        ->and(Job::count())->toBe(2);
    expect(Normalizer::canonicalUrl('https://www.X.test/a/?b=2&utm_campaign=z&a=1#f'))->toBe('x.test/a?a=1&b=2');
});

it('still merges a job stored before location buckets existed (blank location)', function () {
    $a = src1Source('jobicy');
    $ing = app(JobIngestor::class);
    $legacy = hash('sha256', Normalizer::title('Legacy Role').'|'.Normalizer::company('Old Co').'|');
    Job::create(['title' => 'Legacy Role', 'normalized_title' => 'legacy role', 'company_name' => 'Old Co', 'application_url' => 'https://o.test/1', 'fingerprint' => $legacy, 'status' => 'active', 'first_discovered_at' => now()->subDays(9), 'last_seen_at' => now()]);
    expect($ing->ingest($a, ['external_id' => '1', 'title' => 'Legacy Role', 'company_name' => 'Old Co', 'location' => 'Worldwide', 'application_url' => 'https://jobicy.com/jobs/5', 'original_url' => 'https://jobicy.com/jobs/5']))->toBe('merged')->and(Job::count())->toBe(1);
});

it('shows last run, added, duplicates and errors per source on the admin page and runs a source by hand', function () {
    $s = src1Source('jobicy');
    $admin = makeUser('super_admin');
    Http::fake(['jobicy.com/api/jobs*' => Http::sequence()->push(jobicyBody([jobicyJob(1), jobicyJob(2, 'Data Engineer')]))->push('nope', 500)->push('nope', 500)->push('nope', 500)->push('nope', 500)]);
    $c = Livewire::actingAs($admin)->test(AdminSources::class)->assertSee('never run')->call('runNow', $s->id)->assertSee('fetched 2, added 2, duplicates 0, refreshed 0, rejected 0');
    expect($s->fresh()->status)->toBe('working')->and($s->fresh()->enabled)->toBeFalse();   // a real run and write verified it, and it is still not scheduled
    $c->assertSeeHtml('data-testid="lastrun-jobicy"')->assertSee('added 2')->assertSeeHtml('data-testid="errors-jobicy"');
    expect(DB::table('audit_logs')->where('action', 'source.run_manual')->count())->toBe(1);
    // a failing run shows up as an error
    $this->travel(5)->minutes();
    $c->call('runNow', $s->id);
    expect(DB::table('source_scan_logs')->where('outcome', 'failure')->count())->toBe(1);
    $c->assertSee('run ended as failure');
    Livewire::actingAs(makeUser('candidate'))->test(AdminSources::class)->assertForbidden();
});

it('refuses a manual run for a source awaiting approval and respects the daily cap', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    $admin = makeUser('super_admin');
    Http::fake();
    Livewire::actingAs($admin)->test(AdminSources::class)->call('runNow', Source::where('key', 'adzuna')->value('id'))->assertSee('needs written approval');
    $j = Source::where('key', 'jobicy')->first();
    foreach (range(1, 4) as $i) { DB::table('source_scan_logs')->insert(['source_id' => $j->id, 'outcome' => 'success', 'started_at' => now()->subHours($i)]); }
    Livewire::actingAs($admin)->test(AdminSources::class)->call('runNow', $j->id)->assertSee('reached its limit of 4 runs');
    Http::assertNothingSent();
});
