<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CvOptimization extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array', 'suggested_keywords' => 'array'];
    }

    public function cv() { return $this->belongsTo(Cv::class); }
    public function job() { return $this->belongsTo(Job::class); }
}
