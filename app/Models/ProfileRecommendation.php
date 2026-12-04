<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recommendation one person wrote about another. Only 'accepted' rows are ever shown publicly. */
class ProfileRecommendation extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const HIDDEN = 'hidden';

    protected $guarded = [];

    public function profile(): BelongsTo { return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id'); }

    public function author(): BelongsTo { return $this->belongsTo(User::class, 'author_id'); }
}
