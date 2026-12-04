<?php

namespace App\Services\Employer;

use App\Models\Company;
use App\Models\EmployerMember;
use App\Models\User;

/** One place that answers "which company does this user work for, and can they change it". */
class EmployerAccess
{
    /** One query, for the sidebar label on every page. */
    public static function hasCompany(User $user): bool
    {
        return (bool) \Illuminate\Support\Facades\DB::selectOne(
            'select (exists(select 1 from employer_members where user_id = ?) or exists(select 1 from companies where owner_user_id = ?)) as h',
            [$user->id, $user->id]
        )->h;
    }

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
