<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person endorsing one skill on one profile. Unique per (profile, skill, endorser). */
class SkillEndorsement extends Model
{
    protected $guarded = [];

    public function profile(): BelongsTo { return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id'); }

    public function skill(): BelongsTo { return $this->belongsTo(Skill::class); }
}
