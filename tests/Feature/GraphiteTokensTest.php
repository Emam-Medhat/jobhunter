<?php

/** The Graphite tokens are the single source of the look. These tests read the real files, not a copy. */

function gx_files(string $dir, string $ext): array
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    $out = [];
    foreach ($it as $f) { if (str_ends_with($f->getFilename(), $ext)) { $out[] = $f->getPathname(); } }

    return $out;
}

it('defines every custom property that the stylesheet and the views use', function () {
    $css = ['graphite-tokens.css', 'graphite-system-theme.css', 'fonts.css', 'app.css'];
    $defined = [];
    $used = [];
    foreach ($css as $f) {
        $t = file_get_contents(public_path('css/'.$f));
        preg_match_all('/(--[a-z0-9-]+)\s*:/i', $t, $m); $defined = array_merge($defined, $m[1]);
        preg_match_all('/var\((--[a-z0-9-]+)/i', $t, $m, PREG_SET_ORDER);
        foreach ($m as $x) { $used[$x[1]] = $f; }
    }
    foreach (gx_files(resource_path('views'), '.blade.php') as $f) {
        $t = file_get_contents($f);
        preg_match_all('/(--[a-z0-9-]+)\s*:/i', $t, $m); $defined = array_merge($defined, $m[1]);   // e.g. style="--i: 3"
        preg_match_all('/var\((--[a-z0-9-]+)/i', $t, $m, PREG_SET_ORDER);
        foreach ($m as $x) { $used[$x[1]] = basename($f); }
    }
    $missing = [];
    foreach ($used as $name => $where) {
        if (! in_array($name, $defined, true)) { $missing[$name] = $where; }
    }
    expect($missing)->toBe([]);
});

it('has a light theme and an Arabic scale in the token file, and the system theme repeats the light values exactly', function () {
    $t = file_get_contents(public_path('css/graphite-tokens.css'));
    preg_match('/html\[data-theme="light"\]\s*\{(.*?)\n\}/s', $t, $light);
    expect($light[1] ?? '')->toContain('--color-surface-page')->toContain('--color-text-muted');
    expect($t)->toContain('[dir="rtl"]')->toContain('--text-body-size: 15px')->toContain("'IBM Plex Sans Arabic'");
    preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $light[1], $l, PREG_SET_ORDER);
    $sys = file_get_contents(public_path('css/graphite-system-theme.css'));
    preg_match('/prefers-color-scheme: light\)\s*\{\s*html\[data-theme="system"\]\s*\{(.*?)\n\}/s', $sys, $sm);
    foreach ($l as $d) {
        expect($sm[1] ?? '')->toContain($d[1].': '.trim($d[2]).';');
    }
    // the audited values stay: muted text on dark and the light success shade
    preg_match('/:root\s*\{(.*?)\n\}/s', $t, $dark);
    expect($dark[1])->toContain('--color-text-muted: #8b91a3')->not->toContain('#6d7384');
});

it('loads tokens, then the light theme, then app.css, in every shell', function () {
    foreach (['layouts/app', 'layouts/guest', 'components/layouts/public', 'public/job', 'welcome'] as $v) {
        expect(file_get_contents(resource_path('views/'.$v.'.blade.php')))->toContain("@include('partials.styles')");
    }
    $p = file_get_contents(resource_path('views/partials/styles.blade.php'));
    // every link goes through Assets::url, so the host's 30-day cache cannot serve a stale sheet
    $at = fn ($f) => strpos($p, "Assets::url('css/$f')");
    expect($at('fonts.css'))->toBeLessThan($at('graphite-tokens.css'))->and($at('graphite-tokens.css'))->toBeLessThan($at('graphite-system-theme.css'))->and($at('graphite-system-theme.css'))->toBeLessThan($at('app.css'));
    foreach (['fonts.css', 'graphite-tokens.css', 'graphite-system-theme.css', 'app.css'] as $f) { expect(is_file(public_path('css/'.$f)))->toBeTrue(); }
});

it('serves the pages with all three stylesheets', function () {
    $this->get('/login')->assertOk()->assertSee('css/graphite-tokens.css', false)->assertSee('css/graphite-system-theme.css', false)->assertSee('css/fonts.css', false)->assertSee('css/app.css', false);
    $this->actingAs(makeUser('candidate'))->get('/dashboard')->assertOk()->assertSee('css/graphite-tokens.css', false);
});

it('self-hosts the fonts: every file the font CSS names exists, with a licence, and nothing is loaded from a CDN', function () {
    $css = file_get_contents(public_path('css/fonts.css'));
    preg_match_all("/url\('\.\.\/fonts\/([^']+)'\)/", $css, $m);
    expect(count($m[1]))->toBe(6);
    foreach ($m[1] as $f) { expect(is_file(public_path('fonts/'.$f)))->toBeTrue()->and(filesize(public_path('fonts/'.$f)))->toBeGreaterThan(10000); }
    expect(is_file(public_path('fonts/LICENSE-Inter-OFL.txt')))->toBeTrue()->and(is_file(public_path('fonts/LICENSE-IBMPlexSansArabic-OFL.txt')))->toBeTrue();
    foreach (['fonts.css', 'app.css', 'graphite-tokens.css'] as $f) { expect(file_get_contents(public_path('css/'.$f)))->not->toContain('http'); }
    $v = file_get_contents(resource_path('views/layouts/app.blade.php')).file_get_contents(resource_path('views/layouts/guest.blade.php'));
    expect($v)->not->toContain('fonts.googleapis')->not->toContain('fonts.bunny');
});
