<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certification extends Model
{
    use HasFactory;

    protected $table = 'certifications';

    protected $fillable = ['candidate_profile_id','name','issuer','issued_on','expires_on','credential_url'];

    protected function casts(): array
    {
        return ['issued_on'=>'date','expires_on'=>'date'];
    }

    public function candidateProfile(): BelongsTo { return $this->belongsTo(CandidateProfile::class); }
}
