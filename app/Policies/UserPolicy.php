<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool { return $user->can('users.view'); }

    public function manage(User $user, User $target): bool
    {
        if ($target->hasRole(User::ROLE_SUPER_ADMIN) && ! $user->hasRole(User::ROLE_SUPER_ADMIN)) {
            return false;
        }
        return $user->can('users.manage');
    }

    public function assignRoles(User $user, User $target): bool
    {
        return $user->hasRole(User::ROLE_SUPER_ADMIN) && $user->can('roles.assign') && $user->id !== $target->id;
    }
}
