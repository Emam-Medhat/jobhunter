<?php

use App\Models\User;

/*
 * The host has no scheduler, so nothing on it refreshes or expires a listing. These pages must
 * say so, in both languages, next to the numbers and the list that could otherwise be read as
 * current. If the notice disappears the page is claiming more than the deployment does.
 */

it('says on the landing page that this is a fixed import', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('data-testid="snapshot-notice"')
        ->and($html)->toContain('Fixed snapshot: this deployment was imported on 5 December 2026.')
        ->and($html)->toContain('Listings are not refreshed automatically here')
        ->and($html)->toContain('Check the original posting before you apply.');
});

it('says the same at the top of the jobs list once signed in', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get('/jobs')->assertOk()->getContent();

    expect($html)->toContain('data-testid="snapshot-notice"')
        ->and($html)->toContain('imported on 5 December 2026');
});

it('carries the notice in Arabic with an Arabic date', function () {
    $this->withSession(['locale' => 'ar']);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('نسخة ثابتة')
        ->and($html)->toContain('5 ديسمبر 2026')
        ->and($html)->toContain('راجع الإعلان الأصلي قبل التقديم.');
});
