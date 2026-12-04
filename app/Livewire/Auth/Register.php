<?php

namespace App\Livewire\Auth;

use App\Models\CandidateProfile;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class Register extends Component
{
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    /** Browser-reported zone: a hint only, checked against PHP's list and dropped if unknown. */
    public string $timezone = '';

    public function register()
    {
        $key = 'register:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('email', 'Too many registrations from this address. Try again later.');
            return;
        }
        RateLimiter::hit($key, 3600);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create($data);
            $user->forceFill(['timezone' => \App\Support\Dates::validZone($this->timezone)])->save();
            $user->assignRole(User::ROLE_CANDIDATE);
            $user->profile()->create([]);
            CandidateProfile::create(['user_id' => $user->id, 'full_name' => $data['name'], 'email' => $data['email']]);

            return $user;
        });

        event(new Registered($user));
        Auth::login($user);
        session()->regenerate();
        AuditLogger::log('user.registered', $user);

        return redirect()->route('verification.notice');
    }

    public function render()
    {
        return view('livewire.auth.register');
    }
}
