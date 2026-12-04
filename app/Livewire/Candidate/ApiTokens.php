<?php

namespace App\Livewire\Candidate;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Phase O: personal API tokens (read-only API). Plaintext is shown once at creation; only the hash is stored. */
#[Layout('layouts.app')]
class ApiTokens extends Component
{
    public string $name = '';
    public ?string $plainTextToken = null;   // shown exactly once
    public ?string $message = null;

    public function createToken(): void
    {
        $this->validate(['name' => 'required|string|min:3|max:60']);
        if (Auth::user()->tokens()->count() >= 10) {
            $this->message = trans_choice('You have reached the limit of :count active token.|You have reached the limit of :count active tokens.', 10, ['count' => 10]);
            return;
        }
        $this->plainTextToken = Auth::user()->createToken(mb_substr(trim($this->name), 0, 60))->plainTextToken;
        $this->reset('name');
        $this->message = __('Token created. Copy it now: it is shown only once.');
    }

    public function revoke(int $id): void
    {
        Auth::user()->tokens()->where('id', $id)->firstOrFail()->delete();   // own tokens only; Sanctum revokes by deleting the token row
        $this->message = __('Token revoked.');
    }

    public function render()
    {
        return view('livewire.candidate.api-tokens', [
            'tokens' => Auth::user()->tokens()->orderByDesc('created_at')->limit(100)->get(),
        ]);
    }
}
