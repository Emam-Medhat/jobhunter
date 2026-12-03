<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class VerifyEmail extends Component
{
    public bool $sent = false;

    public function mount()
    {
        if (Auth::user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }
    }

    public function resend()
    {
        $key = 'verify:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->addError('resend', 'Please wait before requesting another email.');
            return;
        }
        RateLimiter::hit($key, 300);
        Auth::user()->sendEmailVerificationNotification();
        $this->sent = true;
    }

    public function render()
    {
        return view('livewire.auth.verify-email');
    }
}
