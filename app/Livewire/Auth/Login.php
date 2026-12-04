<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class Login extends Component
{
    public string $email = '';
    public string $password = '';
    public bool $remember = false;

    public function login()
    {
        $this->validate(['email' => 'required|email', 'password' => 'required|string']);

        $key = 'login:'.strtolower($this->email).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.');
            return;
        }

        \App\Support\Throttle::hit('login-ip', request()->ip(), 30, 60, 'email');
        $user = User::where('email', $this->email)->first();
        // Same work whether or not the account exists, so response time does not reveal it.
        $ok = Hash::check($this->password, $user?->password ?? Hash::make('no-such-account'));
        if (! $user || ! $ok) {
            RateLimiter::hit($key, 60);
            $this->addError('email', 'These credentials do not match our records.');
            return;
        }
        if ($user->status !== 'active') {
            $message = 'This account is suspended.';
            if (filled($user->suspended_reason)) {
                $message .= ' '.$user->suspended_reason;
            }
            $this->addError('email', $message);

            return;
        }
        RateLimiter::clear($key);

        // Email one-time code takes the first step when the user turned it on.
        if ($user->login_otp_enabled) {
            $r = \App\Services\Auth\OtpService::issue($user, 'login');
            if (! $r['ok']) {
                $this->addError('email', $r['message']);

                return null;
            }
            session(['otp.user_id' => $user->id, 'otp.remember' => $this->remember, 'otp.expires' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('otp.challenge');
        }

        if ($user->hasTwoFactorEnabled()) {
            session(['two_factor.user_id' => $user->id, 'two_factor.remember' => $this->remember, 'two_factor.expires' => now()->addMinutes(10)->timestamp]);
            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $this->remember);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
