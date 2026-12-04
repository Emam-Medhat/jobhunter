<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phase PF1: publications on a candidate profile. Entered by the owner, shown publicly only when the profile is public. */
class CandidatePublication extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['published_on' => 'date']; }

    public function profile(): BelongsTo { return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id'); }
}
