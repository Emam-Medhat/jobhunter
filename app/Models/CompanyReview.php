<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase REV1: a review of a company by someone who has a real relationship with it -
 * they track the company, or they applied to one of its jobs. Nobody else can write one.
 */
class CompanyReview extends Model
{
    protected $guarded = [];

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** Tracking the company or having applied to one of its jobs is what earns the right to review it. */
    public static function eligible(User $user, Company $company): bool
    {
        if (CompanyWatch::where('user_id', $user->id)->where('company_id', $company->id)->exists()) {
            return true;
        }

        return Application::where('user_id', $user->id)
            ->whereHas('job', fn ($q) => $q->where('company_id', $company->id))
            ->exists();
    }
}
