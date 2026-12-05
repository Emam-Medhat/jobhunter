<?php

use App\Livewire\Auth\Login;
use App\Models\AuditLog;
use App\Models\CandidateProfile;
use App\Models\OAuthAccount;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;

/*
| Sign-in with Google, LinkedIn and GitHub.
|
| The real round trip cannot run here: it needs the provider, a browser and live credentials. So the
| provider's answer is faked at the Socialite driver, and everything after that answer is real code
| against the real database: linking, account creation, the second factor, the error paths.
*/

function providerUser(string $id, ?string $email, mixed $verified = true, string $name = 'Sam Rider'): SocialiteUser
{
    $raw = array_filter(
        ['sub' => $id, 'email' => $email, 'email_verified' => $verified, 'name' => $name],
        fn ($value) => $value !== null
    );

    return (new SocialiteUser)->setRaw($raw)->map([
        'id' => $id,
        'nickname' => null,
        'name' => $name,
        'email' => $email,
        'avatar' => null,
    ]);
}

/** Puts a fake answer, or a fake failure, behind one provider. */
function fakeProviderAnswer(string $driver, ?SocialiteUser $user = null, ?Throwable $error = null): void
{
    $provider = Mockery::mock(SocialiteProvider::class);
    $provider->shouldReceive('scopes')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturn(redirect('https://provider.test/authorize'));

    if ($error) {
        $provider->shouldReceive('user')->andThrow($error);
    } else {
        $provider->shouldReceive('user')->andReturn($user);
    }

    Socialite::shouldReceive('driver')->with($driver)->andReturn($provider);
}

beforeEach(function () {
    config([
        'services.google.client_id' => 'google-id',
        'services.google.client_secret' => 'google-secret',
        'services.google.redirect' => 'https://globaljobhunter.wuaze.com/auth/google/callback',
        'services.linkedin-openid.client_id' => 'linkedin-id',
        'services.linkedin-openid.client_secret' => 'linkedin-secret',
        'services.linkedin-openid.redirect' => 'https://globaljobhunter.wuaze.com/auth/linkedin/callback',
        'services.github.client_id' => 'github-id',
        'services.github.client_secret' => 'github-secret',
        'services.github.redirect' => 'https://globaljobhunter.wuaze.com/auth/github/callback',
    ]);
});

it('sends the browser to each provider with the callback registered on its console', function () {
    $expected = [
        'google' => ['accounts.google.com', 'https://globaljobhunter.wuaze.com/auth/google/callback'],
        'linkedin' => ['www.linkedin.com/oauth/v2/authorization', 'https://globaljobhunter.wuaze.com/auth/linkedin/callback'],
        'github' => ['github.com/login/oauth/authorize', 'https://globaljobhunter.wuaze.com/auth/github/callback'],
    ];

    foreach ($expected as $provider => [$host, $callback]) {
        $response = $this->get('/auth/'.$provider.'/redirect');
        $response->assertRedirect();

        $location = $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        expect($location)->toContain($host)
            ->and($query['redirect_uri'] ?? null)->toBe($callback)
            ->and($query['response_type'] ?? null)->toBe('code')
            ->and($query['client_id'] ?? null)->not->toBeEmpty();
    }
});

it('requests the narrow scopes each provider needs', function () {
    $this->get('/auth/google/redirect');
    parse_str((string) parse_url($this->get('/auth/google/redirect')->headers->get('Location'), PHP_URL_QUERY), $google);
    expect($google['scope'])->toBe('openid profile email');

    parse_str((string) parse_url($this->get('/auth/github/redirect')->headers->get('Location'), PHP_URL_QUERY), $github);
    expect($github['scope'])->toBe('user:email');
});

it('shows the three buttons on the sign-in and registration pages', function () {
    foreach (['/login', '/register'] as $page) {
        $this->get($page)->assertOk()
            ->assertSee('data-testid="social-login"', false)
            ->assertSee('data-testid="social-google"', false)
            ->assertSee('data-testid="social-linkedin"', false)
            ->assertSee('data-testid="social-github"', false)
            ->assertSee('/auth/google/redirect');
    }
});

it('hides a provider that has no credentials instead of showing a dead button', function () {
    config(['services.github.client_id' => null, 'services.github.client_secret' => null]);

    $this->get('/login')->assertOk()
        ->assertSee('data-testid="social-google"', false)
        ->assertDontSee('data-testid="social-github"', false);
});

it('keeps the sign-in page working when every provider is switched off', function () {
    config([
        'services.google.client_id' => null,
        'services.linkedin-openid.client_id' => null,
        'services.github.client_id' => null,
    ]);

    $this->get('/login')->assertOk()
        ->assertDontSee('data-testid="social-login"', false)
        ->assertSee('wire:submit="login"', false);
});

it('refuses to start a provider sign-in that has no credentials', function () {
    config(['services.google.client_id' => null]);

    $this->get('/auth/google/redirect')->assertRedirect(route('login'));
    expect(session('social_error'))->toBe('This sign-in option is not available right now.');
});

it('answers 404 for a provider that is not one of the three', function () {
    $this->get('/auth/twitter/redirect')->assertNotFound();
    $this->get('/auth/twitter/callback')->assertNotFound();
});

it('signs in to the existing account when the provider vouches for the same address', function () {
    $existing = makeUser('candidate', ['email' => 'rider@example.test', 'email_verified_at' => null]);

    fakeProviderAnswer('google', providerUser('google-123', 'rider@example.test'));

    $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($existing);
    expect(User::count())->toBe(1)
        ->and(OAuthAccount::count())->toBe(1)
        ->and($existing->fresh()->email_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('oauth_accounts', [
        'user_id' => $existing->id,
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'rider@example.test',
    ]);
});

it('matches an existing address whatever case the provider sends', function () {
    $existing = makeUser('candidate', ['email' => 'rider@example.test']);

    fakeProviderAnswer('github', providerUser('4242', 'Rider@Example.Test'));

    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($existing);
    expect(User::count())->toBe(1);
});

it('creates a verified candidate account for a brand-new person', function () {
    // The candidate role exists on a seeded install; the registration form relies on the same seeder.
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();

    fakeProviderAnswer('linkedin-openid', providerUser('li-999', 'new.person@example.test', true, 'New Person'));

    $this->get('/auth/linkedin/callback')->assertRedirect(route('dashboard'));

    $user = User::where('email', 'new.person@example.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('New Person')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->hasRole('candidate'))->toBeTrue()
        ->and($user->isSuspended())->toBeFalse();

    $this->assertAuthenticatedAs($user);
    expect(CandidateProfile::where('user_id', $user->id)->exists())->toBeTrue()
        ->and($user->profile()->exists())->toBeTrue()
        ->and(Hash::check('', $user->password))->toBeFalse()
        ->and(strlen((string) $user->password))->toBeGreaterThan(20);
});

it('refuses an address the provider says is not verified', function () {
    fakeProviderAnswer('google', providerUser('google-777', 'someone@example.test', false));

    $this->get('/auth/google/callback')->assertRedirect(route('login'));

    $this->assertGuest();
    expect(User::count())->toBe(0)
        ->and(OAuthAccount::count())->toBe(0)
        ->and(session('social_error'))->toContain('verified email');
});

it('refuses when the provider sends no address at all', function () {
    // What a GitHub account with no verified primary address looks like: Socialite returns no email.
    fakeProviderAnswer('github', providerUser('5150', null, null, 'No Mail'));

    $this->get('/auth/github/callback')->assertRedirect(route('login'));

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

it('keeps a linked identity on its own account when the provider now sends another address', function () {
    $owner = makeUser('candidate', ['email' => 'owner@example.test']);
    $other = makeUser('candidate', ['email' => 'other@example.test', 'email_verified_at' => null]);
    OAuthAccount::create([
        'user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'google-owner',
        'email' => 'owner@example.test', 'linked_at' => now(),
    ]);

    fakeProviderAnswer('google', providerUser('google-owner', 'other@example.test'));

    $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($owner);
    expect($other->fresh()->email_verified_at)->toBeNull()
        ->and(OAuthAccount::where('user_id', $other->id)->count())->toBe(0);
});

it('adds a second provider to the same account without a duplicate', function () {
    $user = makeUser('candidate', ['email' => 'both@example.test']);
    OAuthAccount::create([
        'user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1',
        'email' => 'both@example.test', 'linked_at' => now(),
    ]);

    fakeProviderAnswer('github', providerUser('gh-1', 'both@example.test'));
    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(User::count())->toBe(1)
        ->and(OAuthAccount::where('user_id', $user->id)->count())->toBe(2);
});

it('refuses a suspended account and says why', function () {
    $user = makeUser('candidate', ['email' => 'blocked@example.test']);
    $user->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspended_reason' => 'Spam reports.'])->save();

    fakeProviderAnswer('google', providerUser('g-blocked', 'blocked@example.test'));

    $this->get('/auth/google/callback')->assertRedirect(route('login'));

    $this->assertGuest();
    expect(session('social_error'))->toContain('suspended')->toContain('Spam reports.');
});

it('never answers 500 when the person cancels at the provider', function () {
    $this->get('/auth/google/callback?error=access_denied&state=abc')->assertRedirect(route('login'));

    $this->assertGuest();
    expect(session('social_error'))->toBe('Sign-in was cancelled.');
});

it('never answers 500 when the provider throws', function () {
    fakeProviderAnswer('google', null, new RuntimeException('token endpoint returned 500'));

    $this->get('/auth/google/callback')->assertRedirect(route('login'));

    $this->assertGuest();
    expect(session('social_error'))->toBe('Sign-in could not be completed. Try again.');
});

it('never answers 500 when the state does not match', function () {
    fakeProviderAnswer('linkedin-openid', null, new InvalidStateException);

    $this->get('/auth/linkedin/callback')->assertRedirect(route('login'));

    $this->assertGuest();
    expect(session('social_error'))->toBe('The sign-in link expired. Try again.');
});

it('still asks for the second factor before it signs a two-factor account in', function () {
    $user = makeUser('candidate', ['email' => 'two@example.test']);
    $user->forceFill(['two_factor_secret' => 'ABCDEFGHIJKLMNOP', 'two_factor_confirmed_at' => now()])->save();

    fakeProviderAnswer('google', providerUser('g-two', 'two@example.test'));

    $this->get('/auth/google/callback')->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    expect(session('two_factor.user_id'))->toBe($user->id);
});

it('writes one audit line for a social sign-in', function () {
    $user = makeUser('candidate', ['email' => 'audit@example.test']);

    fakeProviderAnswer('google', providerUser('g-audit', 'audit@example.test'));
    $this->get('/auth/google/callback');

    $log = AuditLog::where('action', 'auth.social_login')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->metadata['provider'])->toBe('google');
});

it('leaves the password sign-in working exactly as before', function () {
    $user = makeUser('candidate', ['email' => 'pass@example.test']);

    Livewire::test(Login::class)
        ->set('email', 'pass@example.test')
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});
