<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateExperience extends Model
{
    use HasFactory;

    protected $table = 'candidate_experiences';

    protected $fillable = ['candidate_profile_id','title','company','location','start_date','end_date','is_current','description'];

    protected function casts(): array
    {
        return ['start_date'=>'date','end_date'=>'date','is_current'=>'boolean'];
    }

    public function candidateProfile(): BelongsTo { return $this->belongsTo(CandidateProfile::class); }
}
