<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use App\Mail\RecoveryCodeUsed;
use App\Services\RecoveryCodes;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use PragmaRX\Google2FA\Google2FA;

#[Layout('layouts.guest')]
class TwoFactorChallenge extends Component
{
    public string $code = '';
    public bool $useRecovery = false;

    public function toggleRecovery(): void
    {
        $this->useRecovery = ! $this->useRecovery;
        $this->reset('code');
        $this->resetErrorBag();
    }

    public function mount()
    {
        if (! session('two_factor.user_id') || session('two_factor.expires', 0) < now()->timestamp) {
            session()->forget(['two_factor.user_id', 'two_factor.remember', 'two_factor.expires']);
            return redirect()->route('login');
        }
    }

    public function verify()
    {
        $this->validate(['code' => $this->useRecovery ? 'required|string|max:20' : 'required|digits:6']);
        $user = User::find(session('two_factor.user_id'));
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('login');
        }

        // Suspended after the password step: the second factor must not let them through.
        if ($user->isSuspended()) {
            session()->forget(['two_factor.user_id', 'two_factor.remember', 'two_factor.expires']);
            $this->addError('code', __('This account is suspended.'));

            return null;
        }

        $key = '2fa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('code', 'Too many attempts. Try again later.');
            return;
        }
        $usedRecovery = false;
        if ($this->useRecovery) {
            $usedRecovery = RecoveryCodes::consume($user, $this->code);
            $ok = $usedRecovery;
        } else {
            $ok = (new Google2FA())->verifyKey($user->two_factor_secret, $this->code);
        }
        if (! $ok) {
            RateLimiter::hit($key, 60);
            $this->addError('code', $this->useRecovery ? __('Invalid or already used recovery code.') : 'Invalid code.');
            return;
        }
        RateLimiter::clear($key);

        $remember = (bool) session('two_factor.remember');
        session()->forget(['two_factor.user_id', 'two_factor.remember', 'two_factor.expires']);
        Auth::login($user, $remember);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        if ($usedRecovery) {
            $left = RecoveryCodes::remaining($user);
            AuditLogger::log('auth.2fa_recovery_used', $user, ['remaining' => $left]);
            try {
                Mail::to($user->email)->send(new RecoveryCodeUsed($user, now(), request()->ip(), $left));
            } catch (\Throwable $e) {
                report($e);   // the sign-in already happened; a mail failure must not undo it
            }
            session()->flash('recovery_left', $left);   // translated when shown, in the language of the page they land on
        }

        return redirect()->intended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.two-factor-challenge');
    }
}
