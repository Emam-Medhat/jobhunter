<?php

use App\Models\User;
use App\Support\Assets;

/*
 * The host serves css and js with a 30-day max-age and no version string, so a replaced
 * stylesheet stayed in the browser's cache and the phone kept rendering the broken layout.
 * These tests fail if any static link loses its version again.
 */

it('versions every static file the landing page links', function () {
    $html = $this->get('/')->assertOk()->getContent();

    foreach (['css/fonts.css', 'css/graphite-tokens.css', 'css/graphite-system-theme.css', 'css/app.css'] as $path) {
        $expected = '/'.$path.'?v='.filemtime(public_path($path));
        expect($html)->toContain($expected);
    }
});

it('versions the script the app layout links', function () {
    $user = User::factory()->create();
    $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();

    expect($html)->toContain('/js/stack-tables.js?v='.filemtime(public_path('js/stack-tables.js')));
});

it('leaves no unversioned link to our own css or js on the pages it renders', function () {
    $user = User::factory()->create();
    $pattern = '#(?:href|src)="([^"]*/(?:css|js)/[^"]*)"#';

    $this->actingAs($user);
    $pages = [
        $this->get('/')->assertOk()->getContent(),
        $this->get('/jobs')->assertOk()->getContent(),
        $this->get('/companies')->assertOk()->getContent(),
        $this->get('/dashboard')->assertOk()->getContent(),
    ];

    foreach ($pages as $html) {
        preg_match_all($pattern, $html, $m);
        expect($m[1])->not->toBe([]);
        foreach ($m[1] as $link) {
            expect($link)->toContain('?v=');
        }
    }
});

it('changes the version when the file changes', function () {
    $path = 'css/app.css';
    $file = public_path($path);
    $before = Assets::url($path);
    $mtime = filemtime($file);

    try {
        touch($file, $mtime - 100);
        clearstatcache(true, $file);
        $after = Assets::url($path);
    } finally {
        touch($file, $mtime);
        clearstatcache(true, $file);
    }

    expect($before)->not->toBe($after)
        ->and($before)->toContain('?v=')
        ->and(Assets::url($path))->toBe($before);
});
