<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CvAnalysis extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['result' => 'array', 'completed_at' => 'datetime'];
    }

    public function cv() { return $this->belongsTo(Cv::class); }
}
