<?php

use App\Models\Cv;
use App\Models\SavedSearch;

function frUser(array $attrs = [], ?string $headline = null)
{
    $u = makeUser('candidate', $attrs);
    $u->candidateProfile->update(['headline' => $headline]);

    return $u->fresh();
}

it('a brand-new user sees all four missing steps with links', function () {
    $u = frUser(['email_verified_at' => null]);
    // Unverified users are redirected away from the dashboard by the `verified` route middleware, so the email line is
    // rendered only if that policy is ever relaxed; the component is tested directly.
    $this->actingAs($u)->get('/dashboard')->assertRedirect();
    $r = \Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Dashboard::class);
    $r->assertSee('data-testid="setup-email"', false)->assertSee('data-testid="setup-headline"', false)->assertSee('data-testid="setup-cv"', false)->assertSee('data-testid="setup-search"', false)
        ->assertSee(route('verification.notice'), false)->assertSee(route('profile'), false)->assertSee(route('cvs'), false)->assertSee(route('saved-searches'), false)->assertDontSee('setup-done');
});

it('each step disappears as soon as it is done and the others stay', function () {
    $u = frUser(['email_verified_at' => now()]);
    $r = $this->actingAs($u)->get('/dashboard');
    $r->assertDontSee('data-testid="setup-email"', false)->assertSee('data-testid="setup-headline"', false);
    $u->candidateProfile->update(['headline' => 'Backend developer']);
    $this->actingAs($u->fresh())->get('/dashboard')->assertDontSee('data-testid="setup-headline"', false)->assertSee('data-testid="setup-cv"', false);
    Cv::create(['user_id' => $u->id, 'version' => 1, 'original_name' => 'a.pdf', 'storage_path' => 'cvs/a.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => hash('sha256', 'a')]);
    $this->actingAs($u->fresh())->get('/dashboard')->assertDontSee('data-testid="setup-cv"', false)->assertSee('data-testid="setup-search"', false);
});

it('another user\'s CV or search does not tick my steps', function () {
    $me = frUser(['email_verified_at' => now()], 'Dev'); $o = makeUser();
    Cv::create(['user_id' => $o->id, 'version' => 1, 'original_name' => 'a.pdf', 'storage_path' => 'cvs/a.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => hash('sha256', 'a')]);
    SavedSearch::create(['user_id' => $o->id, 'name' => 'x', 'filters' => [], 'frequency' => 'off']);
    $this->actingAs($me)->get('/dashboard')->assertSee('data-testid="setup-cv"', false)->assertSee('data-testid="setup-search"', false);
});

it('when all four are done it shows an honest completion line and no list', function () {
    $u = frUser(['email_verified_at' => now()], 'Dev');
    Cv::create(['user_id' => $u->id, 'version' => 1, 'original_name' => 'a.pdf', 'storage_path' => 'cvs/a.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => hash('sha256', 'a')]);
    SavedSearch::create(['user_id' => $u->id, 'name' => 'x', 'filters' => [], 'frequency' => 'off']);
    $this->actingAs($u)->get('/dashboard')->assertOk()->assertSee('data-testid="setup-done"', false)->assertDontSee('data-testid="setup-email"', false)->assertDontSee('Finish setting up');
});
