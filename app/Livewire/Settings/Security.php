<?php

namespace App\Livewire\Settings;

use App\Services\AuditLogger;
use App\Services\RecoveryCodes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;
use PragmaRX\Google2FA\Google2FA;

#[Layout('layouts.app')]
class Security extends Component
{
    public ?string $pendingSecret = null;
    public string $code = '';
    public string $current_password = '';
    public string $off_password = '';
    public string $regen_password = '';
    public string $new_password = '';
    public string $new_password_confirmation = '';
    public string $message = '';
    /** @var array<int,string> shown once after they are generated, never stored in plain */
    public array $newCodes = [];

    public function startTwoFactor()
    {
        abort_if(Auth::user()->hasTwoFactorEnabled(), 403);
        $this->pendingSecret = (new Google2FA())->generateSecretKey();
    }

    public function otpUri(): ?string
    {
        if (! $this->pendingSecret) {
            return null;
        }

        return (new Google2FA())->getQRCodeUrl(config('app.name'), Auth::user()->email, $this->pendingSecret);
    }

    public function confirmTwoFactor()
    {
        $this->validate(['code' => 'required|digits:6']);
        $key = '2fa-setup:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('code', __('Too many attempts. Try again later.'));
            return;
        }
        if (! $this->pendingSecret || ! (new Google2FA())->verifyKey($this->pendingSecret, $this->code)) {
            RateLimiter::hit($key, 60);
            $this->addError('code', __('Invalid code.'));
            return;
        }
        Auth::user()->forceFill(['two_factor_secret' => $this->pendingSecret, 'two_factor_confirmed_at' => now()])->save();
        AuditLogger::log('user.2fa_enabled', Auth::user());
        $this->newCodes = RecoveryCodes::generate(Auth::user());
        AuditLogger::log('auth.2fa_recovery_generated', Auth::user());
        $this->reset('pendingSecret', 'code');
        $this->message = __('Two-factor authentication is on.');
    }

    public function disableTwoFactor()
    {
        $this->validate(['off_password' => 'required']);
        if (! Hash::check($this->off_password, Auth::user()->password)) {
            $this->addError('off_password', __('Wrong password.'));
            return;
        }
        Auth::user()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        RecoveryCodes::clear(Auth::user());
        $this->newCodes = [];
        AuditLogger::log('user.2fa_disabled', Auth::user());
        $this->reset('off_password');
        $this->message = __('Two-factor authentication is off.');
    }

    /** New set behind the password; the old set stops working at once. */
    public function regenerateRecoveryCodes()
    {
        abort_unless(Auth::user()->hasTwoFactorEnabled(), 403);
        $this->validate(['regen_password' => 'required']);
        $key = '2fa-regen:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('regen_password', __('Too many attempts. Try again later.'));
            return;
        }
        if (! Hash::check($this->regen_password, Auth::user()->password)) {
            RateLimiter::hit($key, 60);
            $this->addError('regen_password', __('The password is incorrect.'));
            return;
        }
        RateLimiter::clear($key);
        $this->newCodes = RecoveryCodes::generate(Auth::user());
        AuditLogger::log('auth.2fa_recovery_generated', Auth::user());
        $this->reset('regen_password');
        $this->message = __('New recovery codes created. The old ones no longer work.');
    }

    public function toggleLoginOtp(): void
    {
        $user = Auth::user();
        $user->forceFill(['login_otp_enabled' => ! $user->login_otp_enabled])->save();
        AuditLogger::log($user->login_otp_enabled ? 'auth.otp_enabled' : 'auth.otp_disabled', $user);
        $this->message = $user->login_otp_enabled
            ? __('Email sign-in codes are on. Your next sign-in will ask for a code we email you.')
            : __('Email sign-in codes are off.');
    }

    public function changePassword()
    {
        $this->validate([
            'current_password' => 'required',
            'new_password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);
        if (! Hash::check($this->current_password, Auth::user()->password)) {
            $this->addError('current_password', __('Wrong password.'));
            return;
        }
        Auth::user()->update(['password' => $this->new_password]);
        AuditLogger::log('user.password_changed', Auth::user());
        $this->reset('current_password', 'new_password', 'new_password_confirmation');
        $this->message = __('Password changed.');
    }

    public function render()
    {
        return view('livewire.settings.security', ['enabled' => Auth::user()->hasTwoFactorEnabled(), 'codesLeft' => Auth::user()->hasTwoFactorEnabled() ? RecoveryCodes::remaining(Auth::user()) : 0, 'otpUri' => $this->otpUri()]);
    }
}
