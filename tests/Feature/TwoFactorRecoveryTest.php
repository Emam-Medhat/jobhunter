<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Settings\Security;
use App\Models\AuditLog;
use App\Services\RecoveryCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

function rcUser(string $email = 'rc@example.test'): array
{
    $secret = (new Google2FA())->generateSecretKey();
    $u = makeUser('candidate', ['email' => $email, 'password' => 'Str0ngPassw0rd']);
    $u->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

    return [$u->fresh(), $secret];
}
function rcToChallenge(string $email = 'rc@example.test'): void
{
    Livewire::test(Login::class)->set('email', $email)->set('password', 'Str0ngPassw0rd')->call('login')->assertRedirect(route('two-factor.challenge'));
}

it('stores only a keyed hash of each code, ten of them, and the plain codes never appear in the database', function () {
    [$u] = rcUser();
    $codes = RecoveryCodes::generate($u);
    expect($codes)->toHaveCount(10)->and(array_unique($codes))->toHaveCount(10);
    $rows = DB::table('two_factor_recovery_codes')->where('user_id', $u->id)->get();
    expect($rows)->toHaveCount(10);
    foreach ($codes as $c) {
        expect($c)->toMatch('/^[a-z2-9]{5}-[a-z2-9]{5}$/');
        foreach ($rows as $r) { expect($r->code_hash)->not->toContain(str_replace('-', '', $c))->and($r->code_hash)->toHaveLength(64); }
        expect($rows->pluck('code_hash')->contains(RecoveryCodes::hash($c)))->toBeTrue();
    }
    expect(json_encode(DB::table('two_factor_recovery_codes')->get()))->not->toContain(str_replace('-', '', $codes[0]));
});

it('a recovery code signs in once; the same code fails afterwards; a wrong code fails', function () {
    [$u] = rcUser();
    [$a, $b] = RecoveryCodes::generate($u);
    rcToChallenge();
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', 'zzzzz-zzzzz')->call('verify')->assertHasErrors('code');
    $this->assertGuest();
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', strtoupper($a))->call('verify')->assertRedirect(route('dashboard'));   // case and the dash do not matter
    $this->assertAuthenticatedAs($u);
    expect(RecoveryCodes::remaining($u))->toBe(9)->and(DB::table('two_factor_recovery_codes')->whereNotNull('used_at')->count())->toBe(1);
    auth()->logout(); session()->flush();
    rcToChallenge();
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', $a)->call('verify')->assertHasErrors('code');   // already used
    $this->assertGuest();
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', $b)->call('verify')->assertRedirect(route('dashboard'));
    expect(AuditLog::where('action', 'auth.2fa_recovery_used')->count())->toBe(2);
});

it('a recovery code of another account does not work, and the TOTP path still works and is not fooled by a code', function () {
    [$u, $secret] = rcUser();
    [$other] = rcUser('other@example.test');
    $theirs = RecoveryCodes::generate($other)[0];
    rcToChallenge();
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', $theirs)->call('verify')->assertHasErrors('code');
    $this->assertGuest();
    Livewire::test(TwoFactorChallenge::class)->set('code', $theirs)->call('verify')->assertHasErrors('code');   // recovery mode off: 6 digits only
    Livewire::test(TwoFactorChallenge::class)->set('code', (new Google2FA())->getCurrentOtp($secret))->call('verify')->assertRedirect(route('dashboard'));
});

it('wrong recovery codes are rate limited like TOTP codes', function () {
    [$u] = rcUser();
    $real = RecoveryCodes::generate($u)[0];
    RateLimiter::clear('2fa:'.$u->id);
    rcToChallenge();
    $t = Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery');
    for ($i = 0; $i < 5; $i++) { $t->set('code', 'bbbbb-bbbbb')->call('verify'); }
    $t->set('code', $real)->call('verify')->assertHasErrors('code');   // blocked even with the right code
    $this->assertGuest();
    expect(RecoveryCodes::remaining($u))->toBe(10);
});

it('enabling two-factor shows ten codes once; regenerating needs the password and kills the whole old set', function () {
    $u = makeUser('candidate', ['email' => 'set@example.test', 'password' => 'Str0ngPassw0rd']);
    $secret = (new Google2FA())->generateSecretKey();
    $t = Livewire::actingAs($u)->test(Security::class)->set('pendingSecret', $secret)->set('code', (new Google2FA())->getCurrentOtp($secret))->call('confirmTwoFactor');
    $first = $t->get('newCodes');
    expect($first)->toHaveCount(10)->and(RecoveryCodes::remaining($u))->toBe(10);
    $t->assertSee($first[0]);
    // wrong password: nothing changes
    $t->set('regen_password', 'nope')->call('regenerateRecoveryCodes')->assertHasErrors('regen_password');
    expect(RecoveryCodes::consume($u, $first[0]))->toBeTrue();   // old set still valid until a real regenerate
    $t->set('regen_password', 'Str0ngPassw0rd')->call('regenerateRecoveryCodes');
    $second = $t->get('newCodes');
    expect($second)->toHaveCount(10)->and(array_intersect($first, $second))->toBe([]);
    foreach ($first as $c) { expect(RecoveryCodes::consume($u, $c))->toBeFalse(); }
    expect(RecoveryCodes::remaining($u))->toBe(10)->and(RecoveryCodes::consume($u, $second[3]))->toBeTrue();
    expect(AuditLog::where('action', 'auth.2fa_recovery_generated')->count())->toBe(2);
    // a fresh page load does not show codes again
    Livewire::actingAs($u)->test(Security::class)->assertSet('newCodes', [])->assertSee('9')->assertDontSee($second[0]);
    // turning 2FA off deletes the set
    Livewire::actingAs($u)->test(Security::class)->set('current_password', 'Str0ngPassw0rd')->call('disableTwoFactor');
    expect(DB::table('two_factor_recovery_codes')->where('user_id', $u->id)->count())->toBe(0);
});

it('regenerating is not available without two-factor, and another user cannot regenerate mine', function () {
    $u = makeUser('candidate', ['password' => 'Str0ngPassw0rd']);
    Livewire::actingAs($u)->test(Security::class)->set('regen_password', 'Str0ngPassw0rd')->call('regenerateRecoveryCodes')->assertForbidden();
    [$victim] = rcUser('victim@example.test');
    $codes = RecoveryCodes::generate($victim);
    Livewire::actingAs($u)->test(Security::class)->set('regen_password', 'Str0ngPassw0rd')->call('regenerateRecoveryCodes')->assertForbidden();
    expect(RecoveryCodes::remaining($victim))->toBe(10)->and(RecoveryCodes::consume($victim, $codes[0]))->toBeTrue();
});

it('the login challenge offers the recovery link, in Arabic too, and the last code warns', function () {
    [$u] = rcUser();
    $codes = RecoveryCodes::generate($u);
    rcToChallenge();
    Livewire::test(TwoFactorChallenge::class)->assertSee('I lost my device')->call('toggleRecovery')->assertSee('Recovery code')->assertSee('Use the code from my authenticator app');
    app()->setLocale('ar');
    Livewire::test(TwoFactorChallenge::class)->assertSee('فقدت جهازي: استخدم رمز استرداد');
    app()->setLocale('en');
    DB::table('two_factor_recovery_codes')->where('user_id', $u->id)->whereNull('used_at')->where('code_hash', '!=', RecoveryCodes::hash($codes[0]))->update(['used_at' => now()]);
    Livewire::test(TwoFactorChallenge::class)->call('toggleRecovery')->set('code', $codes[0])->call('verify')->assertRedirect(route('dashboard'));
    expect(session('recovery_left'))->toBe(0);
    $html = $this->get('/dashboard')->assertOk()->getContent();
    expect($html)->toContain('data-testid="flash-status"')->toContain('last recovery code');
});

it('every recovery string has an Arabic translation, with six plural forms where plural', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    foreach (['I lost my device: use a recovery code', 'Recovery code', 'Invalid or already used recovery code.', 'Save these recovery codes now. They are shown only once.', 'Create recovery codes'] as $k) { expect($ar)->toHaveKey($k); }
    expect(count(explode('|', $ar[':count recovery code left|:count recovery codes left'])))->toBe(6);
});

it('isolates the display name in the welcome line, for Latin and Arabic names, and escapes it', function () {
    foreach (['Match Run Fixture', 'إمام مدحت', '<b>x</b>'] as $name) {
        $u = \App\Models\User::factory()->create(['name' => $name, 'locale' => 'ar']);
        $html = $this->actingAs($u)->get('/dashboard')->assertOk()->getContent();
        expect($html)->toContain('<bdi>'.e($name).'</bdi>');
    }
    expect($html)->not->toContain('<bdi><b>');
});
