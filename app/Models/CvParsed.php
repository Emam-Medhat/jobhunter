<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CvParsed extends Model
{
    protected $table = 'cv_parsed';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'user_corrected' => 'boolean', 'corrected_at' => 'datetime'];
    }

    public function cv() { return $this->belongsTo(Cv::class); }
}
