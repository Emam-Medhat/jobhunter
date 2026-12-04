<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\Auth\OtpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class OtpChallenge extends Component
{
    public string $code = '';
    public string $message = '';

    public function mount()
    {
        if (! session('otp.user_id') || session('otp.expires', 0) < now()->timestamp) {
            session()->forget(['otp.user_id', 'otp.remember', 'otp.expires']);

            return redirect()->route('login');
        }
    }

    private function user(): ?User
    {
        return User::find(session('otp.user_id'));
    }

    public function verify()
    {
        $this->validate(['code' => 'required|digits:6']);
        $user = $this->user();
        if (! $user) {
            return redirect()->route('login');
        }

        // Suspended after the password step: the code must not let them through.
        if ($user->isSuspended()) {
            session()->forget(['otp.user_id', 'otp.remember', 'otp.expires']);
            $this->addError('code', __('This account is suspended.'));

            return null;
        }

        $key = 'otp:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $this->addError('code', __('Too many attempts. Try again later.'));

            return null;
        }

        $r = OtpService::verify($user, $this->code);
        if (! $r['ok']) {
            RateLimiter::hit($key, 60);
            $this->addError('code', __($r['message']));

            return null;
        }

        RateLimiter::clear($key);
        $remember = (bool) session('otp.remember');
        session()->forget(['otp.user_id', 'otp.remember', 'otp.expires']);
        Auth::login($user, $remember);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('dashboard'));
    }

    public function resend()
    {
        $user = $this->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $key = 'otp-resend:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->message = __('You have requested several codes already. Wait a few minutes.');

            return null;
        }
        RateLimiter::hit($key, 600);

        $r = OtpService::issue($user, 'login');
        $this->message = $r['ok'] ? __('A new code is on its way.') : __($r['message']);

        return null;
    }

    public function render()
    {
        return view('livewire.auth.otp-challenge', ['email' => OtpService::maskEmail((string) $this->user()?->email)]);
    }
}
