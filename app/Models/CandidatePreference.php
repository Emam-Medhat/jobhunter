<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidatePreference extends Model
{
    protected $fillable = ['candidate_profile_id', 'preferred_countries', 'preferred_cities', 'preferred_employment_types', 'target_titles', 'target_seniority', 'salary_floor_period'];

    protected function casts(): array
    {
        return ['preferred_countries' => 'array', 'preferred_cities' => 'array', 'preferred_employment_types' => 'array', 'target_titles' => 'array'];
    }

    public function candidateProfile(): BelongsTo { return $this->belongsTo(CandidateProfile::class); }
}
