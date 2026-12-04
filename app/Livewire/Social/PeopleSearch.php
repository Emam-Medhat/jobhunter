<?php

namespace App\Livewire\Social;

use App\Models\CandidateProfile;
use App\Models\UserBlock;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase SRCH1: find people by name, company, skill and location.
 *
 * Only profiles their owner made public are searchable. Name and location use a prefix match, which is
 * what the indexes on candidate_profiles can serve; company and skill match anywhere in the value and
 * run through the existing indexes on candidate_experiences.company and skills.name.
 */
#[Layout('layouts.app')]
class PeopleSearch extends Component
{
    use WithPagination;

    #[Url(as: 'name')]
    public string $name = '';

    #[Url(as: 'company')]
    public string $company = '';

    #[Url(as: 'skill')]
    public string $skill = '';

    #[Url(as: 'location')]
    public string $location = '';

    public function updated(): void { $this->resetPage(); }

    public function clear(): void
    {
        $this->reset('name', 'company', 'skill', 'location');
        $this->resetPage();
    }

    public function render()
    {
        $name = trim($this->name);
        $company = trim($this->company);
        $skill = trim($this->skill);
        $location = trim($this->location);
        $searched = $name !== '' || $company !== '' || $skill !== '' || $location !== '';

        $people = null;
        if ($searched) {
            $hidden = UserBlock::relatedIds((int) Auth::id());

            $people = CandidateProfile::query()
                ->join('users', 'users.id', '=', 'candidate_profiles.user_id')
                ->where('users.profile_public', true)
                ->whereNotIn('candidate_profiles.user_id', $hidden)   // a block hides both people from each other
                ->when($name !== '', fn ($q) => $q->where('candidate_profiles.full_name', 'like', $name.'%'))
                ->when($location !== '', fn ($q) => $q->where(function ($w) use ($location) {
                    $w->where('candidate_profiles.current_city', 'like', $location.'%')
                        ->orWhere('candidate_profiles.current_country', 'like', $location.'%');
                }))
                ->when($company !== '', fn ($q) => $q->whereHas('experiences', fn ($e) => $e->where('company', 'like', '%'.$company.'%')))
                ->when($skill !== '', fn ($q) => $q->whereHas('skills', fn ($s) => $s->where('name', 'like', '%'.$skill.'%')))
                ->with(['user:id,name,profile_slug', 'skills:id,name', 'experiences:id,candidate_profile_id,title,company,is_current'])
                ->select('candidate_profiles.*')
                ->orderBy('candidate_profiles.full_name')
                ->paginate(20);
        }

        return view('livewire.social.people-search', [
            'people' => $people,
            'searched' => $searched,
        ]);
    }
}
