<?php

use App\Models\Job;
use App\Models\Source;
use App\Models\SourceJobRecord;
use Illuminate\Support\Facades\Http;

function linkFixture(Source $source, string $url, string $title): Job
{
    $job = Job::create([
        'title' => $title, 'normalized_title' => strtolower($title), 'company_name' => 'Link Co',
        'application_url' => $url, 'fingerprint' => hash('sha256', $title.$url),
        'first_discovered_at' => now(), 'last_seen_at' => now(), 'status' => 'active',
    ]);
    SourceJobRecord::create([
        'job_id' => $job->id, 'source_id' => $source->id, 'external_id' => $title,
        'original_url' => $url, 'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    return $job;
}

it('samples stored links per source and reports honest status counts', function () {
    $source = Source::create(['key' => 'remotive', 'name' => 'Remotive', 'status' => 'working', 'enabled' => false]);
    linkFixture($source, 'https://example.com/ok', 'Ok job');
    linkFixture($source, 'https://example.com/gone', 'Gone job');
    linkFixture($source, 'https://example.com/blocked', 'Blocked job');

    Http::fake([
        'example.com/ok' => Http::response('', 200),
        'example.com/gone' => Http::response('', 404),
        'example.com/blocked' => Http::response('', 403),
    ]);

    $path = sys_get_temp_dir().'/links-test.json';
    @unlink($path);

    $this->artisan('jobs:check-links', ['--per-source' => 5, '--delay' => 0, '--json' => $path])->assertExitCode(0);

    $report = json_decode(file_get_contents($path), true);
    expect($report)->toHaveCount(1)
        ->and($report[0]['source'])->toBe('remotive')
        ->and($report[0]['checked'])->toBe(3)
        ->and($report[0]['counts']['ok'])->toBe(1)
        ->and($report[0]['counts']['gone'])->toBe(1)
        ->and($report[0]['counts']['blocked'])->toBe(1);

    // Read-only: the postings are untouched.
    expect(Job::count())->toBe(3)
        ->and(SourceJobRecord::where('original_url', 'https://example.com/ok')->exists())->toBeTrue();
});

it('falls back to GET when a host refuses HEAD', function () {
    $source = Source::create(['key' => 'remoteok', 'name' => 'Remote OK', 'status' => 'working', 'enabled' => false]);
    linkFixture($source, 'https://example.com/head-refused', 'Refused job');

    Http::fake([
        'example.com/head-refused' => Http::sequence()->push('', 405)->push('', 200),
    ]);

    $this->artisan('jobs:check-links', ['--per-source' => 1, '--delay' => 0])->assertExitCode(0);

    Http::assertSentCount(2);
});

it('reports unreachable hosts instead of pretending they are fine', function () {
    $source = Source::create(['key' => 'lever', 'name' => 'Lever', 'status' => 'working', 'enabled' => false]);
    linkFixture($source, 'https://unreachable.invalid/job', 'Dead host job');

    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('connection refused'));

    $path = sys_get_temp_dir().'/links-unreachable.json';
    @unlink($path);
    $this->artisan('jobs:check-links', ['--per-source' => 1, '--delay' => 0, '--json' => $path])->assertExitCode(0);

    $report = json_decode(file_get_contents($path), true);
    expect($report[0]['counts']['unreachable'])->toBe(1);
});
