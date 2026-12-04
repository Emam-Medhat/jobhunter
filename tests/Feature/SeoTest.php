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

it('points robots.txt at the sitemap', function () {
    $robots = file_get_contents(public_path('robots.txt'));
    expect($robots)->toContain('Sitemap:');
    expect($robots)->toContain('/sitemap.xml');
    expect($robots)->toContain('Disallow: /admin');
});

it('keeps every source private by default with a per-source switch', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);

    expect(\App\Models\Source::where('public_visible', true)->count())->toBe(0);

    $s = \App\Models\Source::where('key', 'greenhouse')->first();
    $s->forceFill(['public_visible' => true])->save();

    expect($s->fresh()->public_visible)->toBeTrue();
    expect(\App\Models\Source::where('public_visible', true)->count())->toBe(1);
});
