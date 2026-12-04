<?php

use App\Models\Job;
use App\Models\Source;

/** Which sources may be shown to a logged-out visitor, decided from their own terms (STATUS.md, SRC-TERMS). */

it('opens public display for exactly the four sources whose terms allow it', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    expect(Source::where('public_visible', true)->pluck('key')->sort()->values()->all())
        ->toBe(['himalayas', 'jobicy', 'remoteok', 'remotive']);
    expect(Source::where('public_visible', false)->pluck('key')->sort()->values()->all())
        ->toBe(['adzuna', 'arbeitnow', 'eures', 'greenhouse', 'jooble', 'lever', 'usajobs']);
});

it('allows no structured data yet, because two sources forbid it and two are unread', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    expect(Source::where('structured_data_allowed', true)->count())->toBe(0);
});

it('still keeps job pages behind the login until the public page exists', function () {
    $job = Job::create(['title' => 'Public Gate', 'normalized_title' => 'public gate', 'company_name' => 'Acme', 'location' => 'Cairo',
        'application_url' => 'https://example.com/pg/1', 'fingerprint' => hash('sha256', 'pubgate'.microtime()),
        'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()]);

    $this->get(route('jobs.show', $job))->assertRedirect();
    $this->assertGuest();
});

function pubJob(string $sourceKey, array $over = [], ?string $apply = 'https://src.example/apply/1'): Job
{
    test()->seed(\Database\Seeders\SourceSeeder::class);
    $job = Job::create($over + ['title' => 'Public Role', 'normalized_title' => 'public role', 'company_name' => 'Acme Ltd', 'location' => 'Cairo, Egypt',
        'application_url' => 'https://src.example/apply/1', 'fingerprint' => hash('sha256', 'pub'.microtime().$sourceKey), 'description' => '<p>Real text</p><script>alert(1)</script>',
        'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => '2026-12-01 10:00:00', 'employment_type' => 'full_time']);
    \App\Models\SourceJobRecord::create(['job_id' => $job->id, 'source_id' => Source::where('key', $sourceKey)->value('id'), 'external_id' => 'x'.$job->id,
        'original_url' => 'https://src.example/listing/'.$job->id, 'application_url' => $apply, 'first_seen_at' => now(), 'last_seen_at' => now()]);

    return $job;
}

it('shows a public page with the source name, a link to the original listing and the unchanged apply link, and no JSON-LD', function () {
    foreach (['remotive' => 'Remotive', 'remoteok' => 'Remote OK', 'himalayas' => 'Himalayas', 'jobicy' => 'Jobicy'] as $key => $name) {
        $job = pubJob($key);
        $this->get(route('public.job', $job))->assertOk()
            ->assertSee($name)->assertSee('https://src.example/listing/'.$job->id, false)->assertSee('href="https://src.example/apply/1"', false)
            ->assertDontSee('application/ld+json', false)->assertDontSee('<script>alert', false);
    }
});

it('does not show a job from a source that is not public, or an expired one, or one with no source', function () {
    $greenhouse = pubJob('greenhouse');
    $this->get(route('public.job', $greenhouse))->assertNotFound();
    $expired = pubJob('himalayas', ['status' => 'expired']);
    $this->get(route('public.job', $expired))->assertNotFound();
    $bare = Job::create(['title' => 'Bare', 'normalized_title' => 'bare', 'company_name' => 'X', 'application_url' => 'https://x.example', 'fingerprint' => hash('sha256', 'bare'.microtime()),
        'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    $this->get(route('public.job', $bare))->assertNotFound();
});

it('emits JobPosting JSON-LD only when the source row allows it, and it parses and matches the page with real values only', function () {
    $job = pubJob('jobicy', ['workplace_type' => 'remote', 'published_at' => null, 'location' => null]);
    Source::where('key', 'jobicy')->update(['structured_data_allowed' => true]);
    $html = $this->get(route('public.job', $job))->assertOk()->getContent();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $d = json_decode($m[1], true);
    expect($d['@type'])->toBe('JobPosting')->and($d['title'])->toBe('Public Role')->and($d['hiringOrganization']['name'])->toBe('Acme Ltd')
        ->and($d['employmentType'])->toBe('FULL_TIME')->and($d['jobLocationType'])->toBe('TELECOMMUTE')
        ->and($d)->not->toHaveKey('datePosted')->not->toHaveKey('jobLocation')->not->toHaveKey('baseSalary');
    expect($html)->toContain('Public Role')->toContain('Acme Ltd');
});
