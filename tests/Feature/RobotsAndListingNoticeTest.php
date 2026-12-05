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

it('ships a robots file with no placeholder and no sitemap line', function () {
    $robots = file_get_contents(public_path('robots.txt'));

    expect($robots)->not->toContain('example.invalid')
        ->and($robots)->not->toContain('Sitemap:')
        ->and($robots)->toContain('User-agent: *')
        ->and($robots)->toContain('Allow: /listing/');
});

it('keeps the signed-in app out of search and the public pages in', function () {
    $robots = file_get_contents(public_path('robots.txt'));

    foreach (['/dashboard', '/jobs', '/companies', '/settings', '/admin', '/applications', '/messages', '/cvs', '/profile', '/notifications'] as $path) {
        expect($robots)->toContain('Disallow: '.$path);
    }
    expect($robots)->toContain('Allow: /');
});

function snapshotJob(): Job
{
    test()->seed(\Database\Seeders\SourceSeeder::class);
    $job = Job::create(['title' => 'Snapshot Role', 'normalized_title' => 'snapshot role', 'company_name' => 'Acme Ltd',
        'location' => 'Cairo, Egypt', 'application_url' => 'https://src.example/apply/1',
        'fingerprint' => hash('sha256', 'snapshot'.microtime()), 'description' => '<p>Real text</p>',
        'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => '2026-12-01 10:00:00']);
    SourceJobRecord::create(['job_id' => $job->id, 'source_id' => Source::where('key', 'remoteok')->value('id'),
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
