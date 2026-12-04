<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use PragmaRX\Google2FA\Google2FA;

#[Layout('layouts.guest')]
class TwoFactorChallenge extends Component
{
    public string $code = '';

    public function mount()
    {
        if (! session('two_factor.user_id') || session('two_factor.expires', 0) < now()->timestamp) {
            session()->forget(['two_factor.user_id', 'two_factor.remember', 'two_factor.expires']);
            return redirect()->route('login');
        }
    }

    public function verify()
    {
        $this->validate(['code' => 'required|digits:6']);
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
        if (! (new Google2FA())->verifyKey($user->two_factor_secret, $this->code)) {
            RateLimiter::hit($key, 60);
            $this->addError('code', 'Invalid code.');
            return;
        }
        RateLimiter::clear($key);

        $remember = (bool) session('two_factor.remember');
        session()->forget(['two_factor.user_id', 'two_factor.remember', 'two_factor.expires']);
        Auth::login($user, $remember);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.two-factor-challenge');
    }
}
