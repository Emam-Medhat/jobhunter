<?php

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run());

it('registers a candidate with role, profile and a verification email', function () {
    Notification::fake();

    Livewire::test(Register::class)
        ->set('name', 'Sara Ali')->set('email', 'sara@example.test')
        ->set('password', 'Str0ngPassw0rd')->set('password_confirmation', 'Str0ngPassw0rd')
        ->call('register')->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'sara@example.test')->firstOrFail();
    expect($user->hasRole('candidate'))->toBeTrue()
        ->and($user->candidateProfile)->not->toBeNull()
        ->and($user->email_verified_at)->toBeNull()
        ->and(Hash::check('Str0ngPassw0rd', $user->password))->toBeTrue();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects weak passwords and duplicate emails', function () {
    User::factory()->create(['email' => 'dup@example.test']);

    Livewire::test(Register::class)
        ->set('name', 'X')->set('email', 'dup@example.test')->set('password', 'short')->set('password_confirmation', 'short')
        ->call('register')->assertHasErrors(['email', 'password']);
});

it('blocks unverified users from the dashboard and allows verified ones', function () {
    $unverified = makeUser('candidate', ['email_verified_at' => null]);
    $this->actingAs($unverified)->get('/dashboard')->assertRedirect(route('verification.notice'));

    $verified = makeUser();
    $this->actingAs($verified)->get('/dashboard')->assertOk()->assertSee('Welcome');
});

it('verifies email through the signed link', function () {
    $user = makeUser('candidate', ['email_verified_at' => null]);
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->get($url)->assertRedirect(route('dashboard'));
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects an unsigned verification link', function () {
    $user = makeUser('candidate', ['email_verified_at' => null]);
    $this->actingAs($user)->get("/email/verify/{$user->id}/".sha1($user->email))->assertForbidden();
});

it('logs in with correct credentials and rejects wrong ones', function () {
    $user = makeUser('candidate', ['email' => 'a@example.test', 'password' => 'Str0ngPassw0rd']);

    Livewire::test(Login::class)->set('email', 'a@example.test')->set('password', 'wrong-password')
        ->call('login')->assertHasErrors('email');
    $this->assertGuest();

    Livewire::test(Login::class)->set('email', 'a@example.test')->set('password', 'Str0ngPassw0rd')
        ->call('login')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('rate limits repeated failed logins', function () {
    makeUser('candidate', ['email' => 'rl@example.test']);
    RateLimiter::clear('login:rl@example.test|127.0.0.1');

    foreach (range(1, 5) as $i) {
        Livewire::test(Login::class)->set('email', 'rl@example.test')->set('password', 'bad-bad-bad')->call('login');
    }
    Livewire::test(Login::class)->set('email', 'rl@example.test')->set('password', 'Password1234')
        ->call('login')->assertHasErrors('email');
    $this->assertGuest();
});

it('refuses login for suspended accounts', function () {
    makeUser('candidate', ['email' => 's@example.test', 'password' => 'Str0ngPassw0rd', 'status' => 'suspended']);

    Livewire::test(Login::class)->set('email', 's@example.test')->set('password', 'Str0ngPassw0rd')
        ->call('login')->assertHasErrors('email');
    $this->assertGuest();
});

it('logs out and invalidates the session', function () {
    $user = makeUser();
    $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));
    $this->assertGuest();
});

it('renders the logout form with a CSRF token', function () {
    $this->actingAs(makeUser())->get('/dashboard')->assertSee('name="_token"', false);
});

it('resets a password through the emailed token', function () {
    Notification::fake();
    $user = makeUser('candidate', ['email' => 'r@example.test']);

    Livewire::test(ForgotPassword::class)->set('email', 'r@example.test')->call('send')->assertSet('sent', true);
    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
        Livewire::test(ResetPassword::class, ['token' => $n->token])
            ->set('email', 'r@example.test')->set('password', 'N3wStrongPass1')->set('password_confirmation', 'N3wStrongPass1')
            ->call('reset_password')->assertRedirect(route('login'));

        return true;
    });
    expect(Hash::check('N3wStrongPass1', $user->fresh()->password))->toBeTrue();
});

it('does not reveal whether an email exists on password reset requests', function () {
    Notification::fake();
    Livewire::test(ForgotPassword::class)->set('email', 'ghost@example.test')->call('send')->assertSet('sent', true);
    Notification::assertNothingSent();
});

it('requires a valid TOTP code when two-factor is enabled', function () {
    $g = new Google2FA();
    $secret = $g->generateSecretKey();
    $user = makeUser('candidate', ['email' => 't@example.test', 'password' => 'Str0ngPassw0rd']);
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

    Livewire::test(Login::class)->set('email', 't@example.test')->set('password', 'Str0ngPassw0rd')
        ->call('login')->assertRedirect(route('two-factor.challenge'));
    $this->assertGuest();

    Livewire::test(TwoFactorChallenge::class)->set('code', '000000')->call('verify')->assertHasErrors('code');
    $this->assertGuest();

    Livewire::test(TwoFactorChallenge::class)->set('code', $g->getCurrentOtp($secret))->call('verify')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('stores the two-factor secret encrypted at rest', function () {
    $user = makeUser();
    $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
    $raw = \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->value('two_factor_secret');
    expect($raw)->not->toContain('JBSWY3DPEHPK3PXP');
});
