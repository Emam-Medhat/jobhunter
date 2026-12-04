<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Mail\RecoveryCodeUsed;
use App\Services\RecoveryCodes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

function rceUser(string $email = 'rce@example.test'): array
{
    $secret = (new Google2FA())->generateSecretKey();
    $u = makeUser('candidate', ['email' => $email, 'password' => 'Str0ngPassw0rd']);
    $u->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

    return [$u->fresh(), $secret];
}

function rceChallenge(string $email = 'rce@example.test'): void
{
    Livewire::test(Login::class)->set('email', $email)->set('password', 'Str0ngPassw0rd')->call('login')->assertRedirect(route('two-factor.challenge'));
}

it('renders the recovery-code alert in English and Arabic with the time, the IP and the advice', function () {
    $u = makeUser('candidate', ['email' => 'rcmail@example.test']);
    $at = Carbon::parse('2026-03-04 09:15:00');

    $en = (new RecoveryCodeUsed($u, $at, '203.0.113.7', 9))->locale('en')->render();
    expect($en)->toContain('203.0.113.7')->toContain('Recovery codes left: 9')
        ->toContain('change your password now')->toContain('2026');

    $ar = (new RecoveryCodeUsed($u, $at, '203.0.113.7', 9))->locale('ar')->render();
    expect($ar)->toContain('203.0.113.7')->toContain('مارس')->toContain('بقيت 9 رموز استرداد')
        ->toContain('غيّر كلمة المرور الآن')->toContain('dir="rtl"')
        ->not->toContain('Recovery codes left');

    $one = (new RecoveryCodeUsed($u, $at, null, 1))->locale('ar')->render();
    expect($one)->toContain('بقي رمز استرداد واحد')->toContain('غير معروف');
});

it('sends the alert to the owner when a recovery code signs in, and not on a normal code', function () {
    Mail::fake();
    [$u] = rceUser('rcmail2@example.test');
    $codes = RecoveryCodes::generate($u);

    rceChallenge('rcmail2@example.test');
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', $codes[0])->call('verify')->assertRedirect(route('dashboard'));

    Mail::assertSent(RecoveryCodeUsed::class, function (RecoveryCodeUsed $m) use ($u) {
        return $m->hasTo($u->email) && $m->remaining === 9 && $m->user->id === $u->id;
    });
    Mail::assertSentCount(1);
});
