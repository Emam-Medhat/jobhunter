<?php

use App\Models\Job;
use App\Models\Source;
use App\Models\SourceJobRecord;

/*
 * robots.txt is a public file on a live site: a placeholder sitemap URL there is a defect, and a
 * Disallow on the public listing pages would keep the only crawlable job content out of search.
 * The public listing page is also the one page a stranger can land on, so it carries the same
 * snapshot notice as the rest of the site.
 */

it('serves a robots file with the real sitemap URL and no placeholder', function () {
    $res = $this->get('/robots.txt')->assertOk();
    $robots = $res->getContent();

    expect($robots)->not->toContain('example.invalid')
        ->and($robots)->toContain('Sitemap: '.url('/sitemap.xml'))
        ->and($robots)->toContain('User-agent: *')
        ->and($robots)->toContain('Allow: /listing/');
});

it('does not leave a static robots file that would shadow the route', function () {
    expect(is_file(public_path('robots.txt')))->toBeFalse();
});

it('keeps the signed-in app out of search and the public pages in', function () {
    $robots = $this->get('/robots.txt')->assertOk()->getContent();

    foreach (['/dashboard', '/jobs', '/companies', '/settings', '/admin', '/applications', '/messages', '/cvs', '/profile', '/notifications'] as $path) {
        expect($robots)->toContain('Disallow: '.$path);
    }
    expect($robots)->toContain('Allow: /');
});

function snapshotJob(?string $description = null, string $sourceKey = 'remoteok'): Job
{
    test()->seed(\Database\Seeders\SourceSeeder::class);
    $job = Job::create(['title' => 'Snapshot Role', 'normalized_title' => 'snapshot role', 'company_name' => 'Acme Ltd',
        'location' => 'Cairo, Egypt', 'application_url' => 'https://src.example/apply/1',
        'fingerprint' => hash('sha256', 'snapshot'.microtime()), 'description' => $description ?? '<p>Real text</p>',
        'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => '2026-12-01 10:00:00']);
    SourceJobRecord::create(['job_id' => $job->id, 'source_id' => Source::where('key', $sourceKey)->value('id'),
        'external_id' => 'snap'.$job->id, 'original_url' => 'https://src.example/listing/'.$job->id,
        'application_url' => 'https://src.example/apply/1', 'first_seen_at' => now(), 'last_seen_at' => now()]);

    return $job;
}

it('warns a visitor on the public listing page that the data is a fixed import', function () {
    $job = snapshotJob();

    $html = $this->get(route('public.job', $job))->assertOk()->getContent();

    expect($html)->toContain('data-testid="snapshot-notice"')
        ->and($html)->toContain('Fixed snapshot: this deployment was imported on 5 December 2026.')
        ->and($html)->toContain('Check the original posting before you apply.');
});

it('carries the same warning in Arabic on the public listing page', function () {
    $job = snapshotJob();
    $this->withSession(['locale' => 'ar']);

    $html = $this->get(route('public.job', $job))->assertOk()->getContent();

    expect($html)->toContain('نسخة ثابتة')
        ->and($html)->toContain('5 ديسمبر 2026');
});

it('does not escape the entities a source already stored', function () {
    // sources hand us HTML, so a real ampersand arrives as &amp;; escaping it again printed &amp;amp;
    $job = snapshotJob('<p>You will report to our Senior AI &amp; Design Lead.</p>');

    $html = $this->get(route('public.job', $job))->assertOk()->getContent();

    expect($html)->toContain('Senior AI &amp; Design Lead.')
        ->and($html)->not->toContain('&amp;amp;');
});

it('gives a stranger a way into the site from the public listing', function () {
    $job = snapshotJob();

    $html = $this->get(route('public.job', $job))->assertOk()->getContent();

    expect($html)->toContain('class="public-head"')
        ->and($html)->toContain('href="'.route('home').'"')
        ->and($html)->toContain('data-testid="public-signin"')
        ->and($html)->toContain('data-testid="public-register"')
        ->and($html)->toContain('data-testid="lang-ar"')
        ->and($html)->toContain('href="'.route('login').'"')
        ->and($html)->toContain('href="'.route('register').'"');
});

it('shows the same ampersand correctly on the signed-in job page', function () {
    $job = snapshotJob('<p>Senior AI &amp; Design Lead</p>');
    $user = \App\Models\User::factory()->create();

    $html = $this->actingAs($user)->get(route('jobs.show', $job))->assertOk()->getContent();

    expect($html)->toContain('Senior AI &amp; Design Lead')
        ->and($html)->not->toContain('&amp;amp;');
});

it('lists the qualifying public listing pages in the sitemap and nothing else', function () {
    $public = snapshotJob();
    $private = snapshotJob(null, 'greenhouse');   // greenhouse is not public-visible

    $body = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($body)->toContain(route('public.job', $public))
        ->and($body)->not->toContain(route('public.job', $private));
});

it('drops a listing from the sitemap the moment its source stops allowing public display', function () {
    $job = snapshotJob();
    expect($this->get('/sitemap.xml')->getContent())->toContain(route('public.job', $job));

    Source::where('key', 'remoteok')->update(['public_visible' => false]);

    expect($this->get('/sitemap.xml')->getContent())->not->toContain(route('public.job', $job));
});
