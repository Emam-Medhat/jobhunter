<?php

use App\Models\Application;
use App\Models\Job;
use App\Models\SavedSearch;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

// Phase O: read-only personal API. Real MySQL (jobhunter_test).

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

it('creates a token from the UI, stores only the hash, and enforces validation and ownership on revoke', function () {
    $u = makeUser('candidate'); $other = makeUser('candidate');
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\ApiTokens::class)
        ->set('name', 'my script')->call('createToken')
        ->assertSet('message', __('Token created. Copy it now: it is shown only once.'));
    $t = PersonalAccessToken::sole();
    expect($t->tokenable_id)->toBe($u->id)->and($t->name)->toBe('my script');
    expect($t->token)->not->toContain('my script');   // hashed, never plaintext
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\ApiTokens::class)
        ->set('name', 'ab')->call('createToken')->assertHasErrors('name');
    // another user cannot revoke it
    Livewire\Livewire::actingAs($other)->test(\App\Livewire\Candidate\ApiTokens::class)->call('revoke', $t->id)->assertNotFound();
    expect(PersonalAccessToken::find($t->id))->not->toBeNull();   // untouched
    // the owner can: Sanctum revokes by deleting the token row
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\ApiTokens::class)->call('revoke', $t->id);
    expect(PersonalAccessToken::find($t->id))->toBeNull();
});

it('requires a token and returns only the owner\'s data', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    Application::create(['user_id' => $a->id, 'title' => 'A Role', 'company_name' => 'ACo', 'stage' => 'applied']);
    Application::create(['user_id' => $b->id, 'title' => 'B Role', 'company_name' => 'BCo', 'stage' => 'interview']);
    SavedSearch::create(['user_id' => $a->id, 'name' => 'a search', 'filters' => ['country' => 'Egypt'], 'frequency' => 'daily']);

    $this->getJson('/api/me')->assertUnauthorized();
    $this->getJson('/api/applications')->assertUnauthorized();

    $token = $a->createToken('t1')->plainTextToken;
    $me = $this->withToken($token)->getJson('/api/me')->assertOk()->json();
    expect($me['email'])->toBe($a->email);

    $apps = $this->withToken($token)->getJson('/api/applications')->assertOk()->json();
    expect(collect($apps)->pluck('title')->all())->toBe(['A Role']);   // never B's rows

    $searches = $this->withToken($token)->getJson('/api/saved-searches')->assertOk()->json();
    expect($searches[0]['name'])->toBe('a search')->and($searches[0]['filters']['country'])->toBe('Egypt');
});

it('serves active jobs and hides expired ones', function () {
    $u = makeUser('candidate');
    $mk = fn (string $status) => Job::create(['title' => "Role $status", 'normalized_title' => "role $status", 'company_name' => 'Co', 'status' => $status, 'description' => 'x', 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'published_at' => now(), 'application_url' => 'https://x.test/'.bin2hex(random_bytes(4)), 'fingerprint' => bin2hex(random_bytes(32)), 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    $active = $mk('active'); $expired = $mk('expired');
    $token = $u->createToken('t')->plainTextToken;
    $j = $this->withToken($token)->getJson('/api/jobs/'.$active->id)->assertOk()->json();
    expect($j['title'])->toBe('Role active')->and($j['country'])->toBe('Egypt');
    $this->withToken($token)->getJson('/api/jobs/'.$expired->id)->assertNotFound();
});

it('is read-only: writes are not routed', function () {
    $u = makeUser('candidate');
    $token = $u->createToken('t')->plainTextToken;
    $this->withToken($token)->postJson('/api/applications', ['title' => 'x'])->assertStatus(405);
    $this->withToken($token)->deleteJson('/api/me')->assertStatus(405);
});
