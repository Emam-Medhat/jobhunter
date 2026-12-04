<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Per-user limits for actions that Livewire calls (route middleware cannot see them). */
class Throttle
{
    /** @throws ValidationException when the user did this too often. */
    public static function hit(string $name, int|string|null $who, int $max, int $decaySeconds, string $field = 'throttle'): void
    {
        $key = 'act:'.$name.':'.($who ?? request()->ip());
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([$field => __('You are doing that too often. Try again in :s seconds.', ['s' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, $decaySeconds);
    }
}
