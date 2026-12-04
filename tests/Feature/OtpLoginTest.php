<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\OtpChallenge;
use App\Livewire\Settings\Security;
use App\Models\User;
use App\Notifications\LoginOtpCode;
use App\Services\Auth\OtpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function otpUser(array $attrs = []): User
{
    $u = makeUser('candidate', $attrs);
    $u->forceFill(['login_otp_enabled' => true])->save();

    return $u->fresh();
}

it('emails a code at sign-in and only signs in once the code is verified', function () {
    Notification::fake();
    $user = otpUser(['email' => 'otp-one@example.test']);

    Livewire::test(Login::class)
        ->set('email', 'otp-one@example.test')->set('password', 'password')
        ->call('login')
        ->assertRedirect(route('otp.challenge'));

    expect(auth()->check())->toBeFalse();
    Notification::assertSentTo($user, LoginOtpCode::class);

    $code = null;
    Notification::assertSentTo($user, LoginOtpCode::class, function ($n) use (&$code) {
        $code = $n->code;

        return true;
    });

    Livewire::test(OtpChallenge::class)->set('code', $code)->call('verify')->assertRedirect(route('dashboard'));
    expect(auth()->id())->toBe($user->id);
});

it('rejects a wrong code and counts the attempt', function () {
    Notification::fake();
    $user = otpUser(['email' => 'otp-two@example.test']);
    OtpService::issue($user, 'login');

    $row = DB::table('otp_codes')->where('user_id', $user->id)->first();

    $r = OtpService::verify($user, '000000');
    expect($r['ok'])->toBeFalse()
        ->and(DB::table('otp_codes')->where('id', $row->id)->value('attempts'))->toBe(1);
});

it('stops accepting codes after five wrong attempts', function () {
    Notification::fake();
    $user = otpUser(['email' => 'otp-three@example.test']);
    $issued = OtpService::issue($user, 'login');

    for ($i = 0; $i < 5; $i++) {
        OtpService::verify($user, '000000');
    }

    $r = OtpService::verify($user, $issued['code']);
    expect($r['ok'])->toBeFalse()->and($r['message'])->toContain('Too many wrong attempts');
});

it('refuses an expired code', function () {
    Notification::fake();
    $user = otpUser(['email' => 'otp-four@example.test']);
    $issued = OtpService::issue($user, 'login');

    DB::table('otp_codes')->where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

    $r = OtpService::verify($user, $issued['code']);
    expect($r['ok'])->toBeFalse()->and($r['message'])->toContain('expired');
});

it('accepts a code once only', function () {
    Notification::fake();
    $user = otpUser(['email' => 'otp-five@example.test']);
    $issued = OtpService::issue($user, 'login');

    expect(OtpService::verify($user, $issued['code'])['ok'])->toBeTrue();
    expect(OtpService::verify($user, $issued['code'])['ok'])->toBeFalse();
});

it('retires the previous code when a new one is issued', function () {
    Notification::fake();
    $user = otpUser(['email' => 'otp-six@example.test']);
    $first = OtpService::issue($user, 'login');
    $second = OtpService::issue($user, 'login');

    expect(DB::table('otp_codes')->where('user_id', $user->id)->count())->toBe(1);
    if ($first['code'] !== $second['code']) {
        expect(OtpService::verify($user, $first['code'])['ok'])->toBeFalse();
    }
    expect(OtpService::verify($user, $second['code'])['ok'])->toBeTrue();
});

it('refuses to send an SMS code when no provider is configured', function () {
    $user = otpUser(['email' => 'otp-seven@example.test']);

    $r = OtpService::issue($user, 'login', OtpService::CHANNEL_SMS);
    expect($r['ok'])->toBeFalse()
        ->and($r['message'])->toContain('No SMS provider')
        ->and(DB::table('otp_codes')->where('user_id', $user->id)->count())->toBe(0);
});

it('lets the user turn email codes on and off from the security page', function () {
    $user = makeUser();

    Livewire::actingAs($user)->test(Security::class)->call('toggleLoginOtp');
    expect($user->fresh()->login_otp_enabled)->toBeTrue();

    Livewire::actingAs($user->fresh())->test(Security::class)->call('toggleLoginOtp');
    expect($user->fresh()->login_otp_enabled)->toBeFalse();
});

it('sends a guest back to the login page instead of showing the code form', function () {
    $this->get(route('otp.challenge'))->assertRedirect(route('login'));
});

it('keeps the plain password sign-in working for users who never turned codes on', function () {
    $user = makeUser('candidate', ['email' => 'plain-login@example.test']);

    Livewire::test(Login::class)->set('email', 'plain-login@example.test')->set('password', 'password')
        ->call('login')->assertRedirect(route('dashboard'));

    expect(auth()->id())->toBe($user->id);
});

it('runs on the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});
