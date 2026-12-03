<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class ForgotPassword extends Component
{
    public string $email = '';
    public bool $sent = false;

    public function send()
    {
        $this->validate(['email' => 'required|email']);
        $key = 'forgot:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Too many requests. Try again later.');
            return;
        }
        RateLimiter::hit($key, 600);

        Password::sendResetLink(['email' => $this->email]);
        // Same answer whether or not the account exists, to avoid account enumeration.
        $this->sent = true;
    }

    public function render()
    {
        return view('livewire.auth.forgot-password');
    }
}
