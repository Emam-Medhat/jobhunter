<?php

namespace App\Livewire\Candidate;

use App\Models\SavedSearch;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Phase L: manage the user's own saved searches (frequency, delete). Strictly scoped to the owner. */
#[Layout('layouts.app')]
class SavedSearches extends Component
{
    public ?string $message = null;

    public function setFrequency(int $id, string $frequency): void
    {
        abort_unless(in_array($frequency, SavedSearch::FREQUENCIES, true), 422);
        $search = SavedSearch::where('user_id', Auth::id())->findOrFail($id);   // ownership enforced
        $search->forceFill(['frequency' => $frequency])->save();
        $this->message = __('Preferences saved.');
    }

    public function delete(int $id): void
    {
        $search = SavedSearch::where('user_id', Auth::id())->findOrFail($id);   // ownership enforced
        $search->delete();   // the user's own saved search row only; jobs and companies are never touched
        $this->message = __('Deleted.');
    }

    public function render()
    {
        return view('livewire.candidate.saved-searches', [
            'searches' => SavedSearch::where('user_id', Auth::id())->orderBy('name')->limit(100)->get(),
        ]);
    }
}
