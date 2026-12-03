<?php

use App\Models\Company;
use App\Models\Job;
use App\Models\Source;

function landingJob(array $o = []): Job
{
    static $n = 0;
    $n++;

    return Job::create(array_merge([
        'title' => "Landing Job $n", 'normalized_title' => "landing job $n", 'company_name' => 'Acme', 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'city' => 'Cairo',
        'workplace_type' => 'remote', 'employment_type' => 'full_time', 'application_url' => 'https://example.com/landing/'.$n,
        'fingerprint' => hash('sha256', 'landing'.$n.microtime()), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(),
        'published_at' => now()->subHour(),
    ], $o));
}

it('shows the landing page to a guest with real catalogue counts', function () {
    landingJob();
    landingJob(['status' => 'expired', 'expired_at' => now()]);
    Company::create(['name' => 'Acme', 'normalized_name' => 'acme', 'slug' => 'acme-'.uniqid()]);
    $src = Source::create(['key' => 'remoteok', 'name' => 'Remote OK', 'status' => 'enabled', 'enabled' => true, 'attribution_text' => 'Jobs from Remote OK']);
    \App\Models\SourceJobRecord::create(['job_id' => Job::query()->where('status', 'active')->first()->id, 'source_id' => $src->id, 'external_id' => 'ok-1', 'original_url' => 'https://remoteok.example/1', 'application_url' => 'https://remoteok.example/1', 'first_seen_at' => now(), 'last_seen_at' => now()]);

    $r = $this->get('/')->assertOk();
    $r->assertSee('Every job here links to the page where you actually apply.');
    // One active job, the expired one is not counted, and the number is the real one - not a marketing figure.
    $r->assertSee('<strong>1</strong>', false);
    $r->assertSee('live jobs');
    $r->assertSee('Remote OK');
    $r->assertSee('Jobs from Remote OK');
    $r->assertSee('Landing Job 1');
    $r->assertSee(route('jobs.show', Job::query()->first()), false);
});

it('hides the stat strip and the latest list when the catalogue is empty', function () {
    $r = $this->get('/')->assertOk();
    $r->assertDontSee('live jobs');
    $r->assertDontSee('data-testid="landing-stats"', false);
    $r->assertDontSee('data-testid="landing-job"', false);
    $r->assertSee('No job posting has been collected on this installation yet.');
});

it('never renders a disabled source and never invents a count', function () {
    Source::create(['key' => 'remoteok', 'name' => 'Remote OK', 'status' => 'disabled', 'enabled' => false]);
    $r = $this->get('/')->assertOk();
    $r->assertDontSee('Remote OK');
    $r->assertSee('No job posting has been collected on this installation yet.');
});

it('sends the landing search to the jobs page and offers sign in and register to a guest', function () {
    $r = $this->get('/')->assertOk();
    $r->assertSee('action="'.route('jobs').'"', false);
    $r->assertSee('data-testid="landing-search"', false);
    $r->assertSee(route('register'), false);
    $r->assertSee(route('login'), false);
    $r->assertSee('Search is free.');
});

it('offers the dashboard instead of sign in links to a signed-in user', function () {
    $user = \App\Models\User::factory()->create();
    $r = $this->actingAs($user)->get('/')->assertOk();
    $r->assertSee(route('dashboard'), false);
    $r->assertSee('You are signed in');
});

it('keeps the security headers on the landing page', function () {
    $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});
