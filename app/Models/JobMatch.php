<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobMatch extends Model
{
    protected $table = 'job_matches';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['components' => 'array', 'matching_skills' => 'array', 'missing_skills' => 'array', 'gate' => 'array', 'strengths' => 'array', 'weaknesses' => 'array', 'computed_at' => 'datetime', 'job_updated_at' => 'datetime'];
    }

    public function job() { return $this->belongsTo(Job::class); }
}
