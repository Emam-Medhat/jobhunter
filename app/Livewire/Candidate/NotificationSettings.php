<?php

namespace App\Livewire\Candidate;

use App\Models\NotificationPreference;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class NotificationSettings extends Component
{
    public string $matches_digest = 'daily';
    public bool $followup_reminders = true;
    public bool $social_activity = true;
    public bool $saved_search_matches = true;
    public bool $channel_database = true;
    public bool $channel_email = true;
    public ?string $message = null;

    public function mount(): void
    {
        $p = NotificationPreference::for(Auth::user());
        $this->matches_digest = $p->matches_digest;
        $this->followup_reminders = $p->followup_reminders;
        $this->social_activity = (bool) $p->social_activity;
        $this->saved_search_matches = (bool) $p->saved_search_matches;
        $this->channel_database = $p->channel_database;
        $this->channel_email = $p->channel_email;
    }

    public function save(): void
    {
        $this->validate(['matches_digest' => 'required|in:off,daily,weekly']);
        NotificationPreference::for(Auth::user())->forceFill([
            'matches_digest' => $this->matches_digest,
            'followup_reminders' => $this->followup_reminders,
            'social_activity' => $this->social_activity,
            'saved_search_matches' => $this->saved_search_matches,
            'channel_database' => $this->channel_database,
            'channel_email' => $this->channel_email,
        ])->save();
        $this->message = 'Saved.';
    }

    public function render() { return view('livewire.candidate.notification-settings'); }
}
