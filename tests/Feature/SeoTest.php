<?php

it('serves a sitemap listing only pages a signed-out visitor can read', function () {
    $res = $this->get('/sitemap.xml');

    $res->assertOk();
    expect($res->headers->get('Content-Type'))->toContain('xml');
    $body = $res->getContent();
    expect($body)->toContain('<urlset');
    expect($body)->toContain('/login');
    expect($body)->toContain('/register');
    expect($body)->not->toContain('/jobs');
    expect($body)->not->toContain('/dashboard');
});

it('publishes canonical and Open Graph tags on the landing page', function () {
    $this->get('/')->assertOk()
        ->assertSee('rel="canonical"', false)
        ->assertSee('og:title', false)
        ->assertSee('og:url', false);
});

it('keeps the signed-in app out of the index', function () {
    $user = makeUser('candidate');

    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('points robots.txt at the real sitemap, never at a placeholder', function () {
    $robots = $this->get('/robots.txt')->assertOk()->getContent();
    expect($robots)->toContain('Sitemap: '.url('/sitemap.xml'))
        ->and($robots)->not->toContain('example.invalid')
        ->and($robots)->toContain('Disallow: /admin')
        ->and($robots)->toContain('Allow: /listing/');
});

it('keeps all but the four attributed sources private with a per-source switch', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);

    expect(\App\Models\Source::where('public_visible', true)->pluck('key')->sort()->values()->all())->toBe(['himalayas', 'jobicy', 'remoteok', 'remotive']);

    $s = \App\Models\Source::where('key', 'greenhouse')->first();
    $s->forceFill(['public_visible' => true])->save();

    expect($s->fresh()->public_visible)->toBeTrue();
    expect(\App\Models\Source::where('public_visible', true)->count())->toBe(5);
});

it('publishes no JobPosting structured data while job pages are behind the sign-in wall', function () {
    $user = makeUser('candidate');
    $company = \App\Models\Company::create(['name' => 'Seo Co', 'normalized_name' => 'seo co']);
    $job = \App\Models\Job::create([
        'title' => 'Seo Role', 'normalized_title' => 'seo role', 'company_id' => $company->id, 'company_name' => 'Seo Co',
        'status' => 'active', 'application_url' => 'https://example.test/seo', 'fingerprint' => sha1('seo-'.uniqid()),
        'first_discovered_at' => now(), 'last_seen_at' => now(),
    ]);

    $page = $this->actingAs($user)->get('/jobs/'.$job->id)->assertOk();
    $html = $page->getContent();

    expect($html)->not->toContain('application/ld+json');
    expect($html)->not->toContain('JobPosting');
    $page->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('turns a signed-out visitor away from a job page', function () {
    $company = \App\Models\Company::create(['name' => 'Gated Co', 'normalized_name' => 'gated co']);
    $job = \App\Models\Job::create([
        'title' => 'Gated Role', 'normalized_title' => 'gated role', 'company_id' => $company->id, 'company_name' => 'Gated Co',
        'status' => 'active', 'application_url' => 'https://example.test/gated', 'fingerprint' => sha1('gated-'.uniqid()),
        'first_discovered_at' => now(), 'last_seen_at' => now(),
    ]);

    $this->get('/jobs/'.$job->id)->assertRedirect();   // to the sign-in page, as designed
});
