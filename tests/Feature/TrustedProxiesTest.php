<?php

it('treats a request as https and sends HSTS only when the proxy is trusted', function () {
    config(['app.trusted_proxies' => '*']);
    $r = $this->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])->get('/login');
    $r->assertOk()->assertHeader('Strict-Transport-Security');
    expect(url('/'))->toStartWith('https://');
});

it('ignores forwarded headers when no proxy is trusted', function () {
    config(['app.trusted_proxies' => null]);
    $r = $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/login');
    $r->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});
