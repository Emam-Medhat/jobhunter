<?php

namespace App\Livewire\Candidate;

use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Appearance preferences: theme (light/dark/system) and language (English/Arabic). Saved to the user row, applied at once. */
#[Layout('layouts.app')]
class UxPrefs extends Component
{
    public string $theme = 'system';
    public string $locale = 'en';
    public string $timezone = '';
    public ?string $message = null;

    public function mount(): void
    {
        $u = Auth::user();
        $this->theme = in_array($u->theme, ['light', 'dark', 'system'], true) ? $u->theme : 'system';
        $this->timezone = (string) \App\Support\Dates::validZone($u->timezone);
        $this->locale = in_array($u->locale, SetUserLocale::LOCALES, true) ? $u->locale : 'en';
    }

    public function save(): void
    {
        $this->validate(['theme' => 'in:light,dark,system', 'locale' => 'in:en,ar', 'timezone' => ['nullable', 'in:'.implode(',', \DateTimeZone::listIdentifiers())]]);
        Auth::user()->forceFill(['theme' => $this->theme, 'locale' => $this->locale, 'timezone' => \App\Support\Dates::validZone($this->timezone)])->save();
        $this->message = __('Preferences saved.');
    }

    public function render()
    {
        return view('livewire.candidate.ux-prefs');
    }
}
