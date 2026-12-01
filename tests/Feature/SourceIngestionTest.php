<?php

use App\Models\Job;
use App\Models\Source;
use App\Services\Sources\Adapters\RemoteOkAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function src(string $key, array $over = []): Source
{
    return Source::create(array_merge(['key' => $key, 'name' => $key, 'status' => 'pending_credentials', 'enabled' => true], $over));
}

function remotivePayload(): array
{
    return ['jobs' => [
        ['id' => 1, 'url' => 'https://remotive.com/remote-jobs/dev-1', 'title' => 'PHP Developer', 'company_name' => 'Acme Inc', 'category' => 'Software Development',
            'job_type' => 'full_time', 'publication_date' => '2026-11-30T10:00:00', 'candidate_required_location' => 'Worldwide', 'salary' => '$40,000 - $50,000', 'description' => '<p>x</p>'],
        ['id' => 2, 'url' => 'https://remotive.com/remote-jobs/dev-2', 'title' => 'Designer', 'company_name' => 'Beta LLC', 'category' => 'Design', 'job_type' => '', 'publication_date' => '2026-11-30T11:00:00', 'candidate_required_location' => 'Europe', 'salary' => '', 'description' => 'y'],
    ]];
}

it('normalises titles, companies and salaries', function () {
    expect(Normalizer::title('Senior PHP Developer (m/w/d)'))->toBe('senior php developer')
        ->and(Normalizer::company('Acme, Inc.'))->toBe(Normalizer::company('ACME Inc'))
        ->and(Normalizer::salary('$40,000 - $50,000'))->toBe([40000, 50000])
        ->and(Normalizer::salary('120k-150k'))->toBe([120000, 150000])
        ->and(Normalizer::salary('competitive'))->toBe([null, null]);
});

it('does not merge unrelated jobs with similar titles', function () {
    expect(Normalizer::fingerprint('PHP Developer', 'Acme', 'Berlin'))->not->toBe(Normalizer::fingerprint('PHP Developer', 'Other Co', 'Berlin'))
        ->and(Normalizer::fingerprint('PHP Developer', 'Acme', 'Berlin'))->not->toBe(Normalizer::fingerprint('PHP Developer', 'Acme', 'Dubai'));
});

it('ingests Remotive jobs with attribution fields and is idempotent', function () {
    Http::fake(['remotive.com/*' => Http::response(remotivePayload())]);
    $s = src('remotive', ['attribution_text' => 'Source: Remotive']);

    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    expect(Job::count())->toBe(2)->and(DB::table('source_job_records')->count())->toBe(2);
    $job = Job::where('title', 'PHP Developer')->first();
    expect($job->salary_min)->toBe(40000)->and($job->application_url)->toBe('https://remotive.com/remote-jobs/dev-1')
        ->and($job->workplace_type)->toBe('remote')->and($job->records->first()->original_url)->toBe('https://remotive.com/remote-jobs/dev-1');

    app(SourceRunner::class)->run($s->fresh(), new RemotiveAdapter(), true);
    expect(Job::count())->toBe(2)->and(DB::table('source_job_records')->count())->toBe(2);
    expect(DB::table('source_scan_logs')->where('outcome', 'success')->count())->toBe(2);
});

it('skips the legal notice row for Remote OK and ingests real rows', function () {
    Http::fake(['remoteok.com/*' => Http::response([
        ['legal' => 'terms'],
        ['id' => '77', 'url' => 'https://remoteok.com/remote-jobs/77', 'position' => 'Laravel Dev', 'company' => 'Zed', 'location' => 'Worldwide', 'epoch' => 1796037642, 'description' => 'd', 'salary_min' => 0, 'salary_max' => 0, 'tags' => ['php']],
    ])]);
    $s = src('remoteok');
    app(SourceRunner::class)->run($s, new RemoteOkAdapter(), true);
    expect(Job::count())->toBe(1)->and(Job::first()->salary_min)->toBeNull();
});

it('merges the same job seen from two sources into one canonical record with two source records', function () {
    Http::fake([
        'remotive.com/*' => Http::response(['jobs' => [['id' => 5, 'url' => 'https://remotive.com/j/5', 'title' => 'PHP Developer', 'company_name' => 'Acme', 'candidate_required_location' => 'Worldwide', 'publication_date' => '2026-11-30T10:00:00', 'salary' => '', 'description' => 'a']]]),
        'remoteok.com/*' => Http::response([['legal' => 'x'], ['id' => '9', 'url' => 'https://remoteok.com/9', 'position' => 'PHP Developer', 'company' => 'Acme', 'location' => 'Worldwide', 'epoch' => 1796037642, 'description' => 'a']]),
    ]);
    app(SourceRunner::class)->run(src('remotive'), new RemotiveAdapter(), true);
    app(SourceRunner::class)->run(src('remoteok'), new RemoteOkAdapter(), true);
    expect(Job::count())->toBe(1)->and(Job::first()->records)->toHaveCount(2);
    expect(DB::table('duplicate_detection_logs')->where('decision', 'merged')->count())->toBe(1);
});

it('records failures, counts them and stores nothing', function () {
    Http::fake(['remotive.com/*' => Http::response('boom', 500)]);
    $s = src('remotive');
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    expect(Job::count())->toBe(0)->and($s->fresh()->consecutive_failures)->toBe(1)
        ->and(DB::table('source_scan_logs')->where('outcome', 'failure')->count())->toBe(1);
});

it('does not run disabled sources and rejects rows missing required fields', function () {
    Http::fake(['remotive.com/*' => Http::response(['jobs' => [['id' => 1, 'title' => '', 'company_name' => 'X', 'url' => '']]])]);
    $s = src('remotive', ['enabled' => false]);
    expect(app(SourceRunner::class)->run($s, new RemotiveAdapter()))->toBeNull();
    app(SourceRunner::class)->run($s, new RemotiveAdapter(), true);
    expect(Job::count())->toBe(0);
});

it('prevents concurrent duplicate runs with a lock', function () {
    Http::fake(['remotive.com/*' => Http::response(remotivePayload())]);
    $s = src('remotive');
    $lock = \Illuminate\Support\Facades\Cache::lock('source-run:remotive', 60);
    $lock->get();
    expect(app(SourceRunner::class)->run($s, new RemotiveAdapter(), true))->toBeNull()->and(Job::count())->toBe(0);
    $lock->release();
});
