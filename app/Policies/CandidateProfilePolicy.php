<?php

namespace App\Policies;

use App\Models\CandidateProfile;
use App\Models\User;

class CandidateProfilePolicy
{
    /** Only the owner may read a candidate's profile. Staff access goes through admin tools with audit logging. */
    public function view(User $user, CandidateProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }

    public function update(User $user, CandidateProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }

    public function delete(User $user, CandidateProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }
}
