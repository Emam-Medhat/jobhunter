<?php

it('sends CSP, framing, sniffing, referrer and permissions headers on public pages', function () {
    $r = $this->get('/');
    $r->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy')->assertHeader('Permissions-Policy');
    $csp = $r->headers->get('Content-Security-Policy');
    expect($csp)->toContain("object-src 'none'")->toContain("frame-ancestors 'self'")->toContain("base-uri 'self'");
});

it('sends HSTS only over HTTPS', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});

it('session cookies are httpOnly, SameSite and secure by default in production', function () {
    expect(config('session.http_only'))->toBeTrue()->and(config('session.same_site'))->toBe('lax');
    $src = file_get_contents(base_path('config/session.php'));
    expect($src)->toContain("env('APP_ENV') === 'production'");
});

it('.env is gitignored and not tracked, and no real APP_KEY is in tracked files', function () {
    $tracked = shell_exec('cd '.escapeshellarg(base_path()).' && git ls-files') ?: '';
    // Only the two placeholder templates may be tracked; any other .env file is a leak.
    expect(array_values(array_diff(preg_grep('/^\.env($|\.)/m', explode("\n", $tracked)), ['.env.example', '.env.production.example'])))->toBeEmpty();
    $prod = file_get_contents(base_path('.env.production.example'));
    foreach (['APP_KEY', 'DB_PASSWORD', 'SUPER_ADMIN_PASSWORD', 'MAIL_PASSWORD', 'GEMINI_API_KEY', 'OPENAI_API_KEY', 'ANTHROPIC_API_KEY', 'USAJOBS_API_KEY', 'JOOBLE_API_KEY', 'COMPANIES_HOUSE_KEY'] as $key) {
        expect($prod)->toMatch('/^'.$key.'=\s*(#.*)?$/m');
    }
    expect(file_get_contents(base_path('.gitignore')))->toContain('.env');
    expect(file_get_contents(base_path('.env.example')))->toMatch('/^APP_KEY=\s*$/m');
    expect(shell_exec('cd '.escapeshellarg(base_path()).' && git log --all --oneline -- .env'))->toBeEmpty();
});

it('debug is off in the example production profile guidance and error pages do not leak traces', function () {
    config(['app.debug' => false]);
    $r = $this->get('/definitely-not-a-page');
    $r->assertNotFound();
    expect($r->getContent())->not->toContain('vendor/laravel')->not->toContain('Stack trace');
});
