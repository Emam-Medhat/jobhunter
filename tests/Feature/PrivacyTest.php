<?php

use App\Livewire\Settings\Privacy;
use App\Livewire\Settings\Security;
use App\Models\AuditLog;
use App\Models\CandidateProfile;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

it('exports only the signed-in user\'s data', function () {
    $a = makeUser('candidate', ['email' => 'a-export@example.test']);
    $b = makeUser('candidate', ['email' => 'b-export@example.test']);
    $b->candidateProfile->update(['headline' => 'B-ONLY-HEADLINE']);

    $json = json_encode(Privacy::exportFor($a));
    expect($json)->toContain('a-export@example.test')->not->toContain('b-export@example.test')->not->toContain('B-ONLY-HEADLINE')
        ->not->toContain('password')->not->toContain('two_factor');
});

it('deletes the account and all personal data after password confirmation', function () {
    $user = makeUser('candidate', ['password' => 'Str0ngPassw0rd']);
    $id = $user->id;

    Livewire::actingAs($user)->test(Privacy::class)->set('password', 'wrong')->call('deleteAccount')->assertHasErrors('password');
    expect(User::withTrashed()->find($id))->not->toBeNull();

    Livewire::actingAs($user)->test(Privacy::class)->set('password', 'Str0ngPassw0rd')->call('deleteAccount')->assertRedirect(route('home'));
    expect(User::withTrashed()->find($id))->toBeNull()
        ->and(CandidateProfile::withTrashed()->where('user_id', $id)->exists())->toBeFalse()
        ->and(DB::table('user_profiles')->where('user_id', $id)->exists())->toBeFalse();
    $this->assertGuest();
});

it('blocks deletion of the last super admin', function () {
    $super = makeUser('super_admin', ['password' => 'Str0ngPassw0rd']);
    Livewire::actingAs($super)->test(Privacy::class)->set('password', 'Str0ngPassw0rd')->call('deleteAccount')->assertHasErrors('password');
    expect(User::find($super->id))->not->toBeNull();
});

it('never writes secrets into audit log metadata', function () {
    $user = makeUser();
    $this->actingAs($user);
    $log = AuditLogger::log('test.action', $user, ['password' => 'hunter2', 'api_token' => 'abc', 'cv_text' => 'my cv', 'note' => 'ok']);
    expect($log->metadata)->toBe(['note' => 'ok']);
});

it('enables two-factor only with a valid code and can disable it with the password', function () {
    $user = makeUser('candidate', ['password' => 'Str0ngPassw0rd']);
    $c = Livewire::actingAs($user)->test(Security::class)->call('startTwoFactor');
    $secret = $c->get('pendingSecret');

    $c->set('code', '123456')->call('confirmTwoFactor')->assertHasErrors('code');
    expect($user->fresh()->hasTwoFactorEnabled())->toBeFalse();

    $c->set('code', (new Google2FA())->getCurrentOtp($secret))->call('confirmTwoFactor')->assertHasNoErrors();
    expect($user->fresh()->hasTwoFactorEnabled())->toBeTrue();

    Livewire::actingAs($user->fresh())->test(Security::class)->set('current_password', 'bad')->call('disableTwoFactor')->assertHasErrors('current_password');
    Livewire::actingAs($user->fresh())->test(Security::class)->set('current_password', 'Str0ngPassw0rd')->call('disableTwoFactor');
    expect($user->fresh()->hasTwoFactorEnabled())->toBeFalse();
    expect(AuditLog::whereIn('action', ['user.2fa_enabled', 'user.2fa_disabled'])->count())->toBe(2);
});

it('changes the password only with the current password', function () {
    $user = makeUser('candidate', ['password' => 'Str0ngPassw0rd']);
    Livewire::actingAs($user)->test(Security::class)->set('current_password', 'nope')->set('new_password', 'An0therStrongPw')->set('new_password_confirmation', 'An0therStrongPw')
        ->call('changePassword')->assertHasErrors('current_password');
    Livewire::actingAs($user)->test(Security::class)->set('current_password', 'Str0ngPassw0rd')->set('new_password', 'An0therStrongPw')->set('new_password_confirmation', 'An0therStrongPw')
        ->call('changePassword')->assertHasNoErrors();
    expect(\Illuminate\Support\Facades\Hash::check('An0therStrongPw', $user->fresh()->password))->toBeTrue();
});

it('sends security headers and a correlation id', function () {
    $r = $this->get('/');
    $r->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Correlation-ID');
});

it('keeps database isolation: tests run only against a *_test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});
