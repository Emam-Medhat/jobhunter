<?php

namespace App\Livewire\Admin;

use App\Models\CandidateProfile;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Overview extends Component
{
    public function render()
    {
        return view('livewire.admin.overview', [
            'users' => User::count(),
            'candidates' => User::role(User::ROLE_CANDIDATE)->count(),
            'staff' => User::role([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])->count(),
            'profiles' => CandidateProfile::count(),
        ]);
    }
}
