<?php

namespace App\Services\Employer;

use App\Models\Company;
use App\Models\EmployerMember;
use App\Models\User;

/** One place that answers "which company does this user work for, and can they change it". */
class EmployerAccess
{
    public static function companyFor(User $user): ?Company
    {
        $companyId = EmployerMember::where('user_id', $user->id)->value('company_id');
        if (! $companyId) {
            return Company::where('owner_user_id', $user->id)->first();
        }

        return Company::find($companyId);
    }

    public static function canManage(User $user, ?Company $company): bool
    {
        if (! $company) {
            return false;
        }

        return $company->owner_user_id === $user->id
            || EmployerMember::where('company_id', $company->id)->where('user_id', $user->id)->exists()
            || $user->isStaff();
    }
}
