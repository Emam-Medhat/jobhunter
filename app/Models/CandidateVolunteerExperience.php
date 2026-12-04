<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phase PF1: volunteerExperiences on a candidate profile. Entered by the owner, shown publicly only when the profile is public. */
class CandidateVolunteerExperience extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['started_on' => 'date', 'ended_on' => 'date']; }

    public function profile(): BelongsTo { return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id'); }
}
