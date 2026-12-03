<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiResult extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['result' => 'array', 'meta' => 'array', 'completed_at' => 'datetime']; }

    public function job() { return $this->belongsTo(Job::class); }
    public function cv() { return $this->belongsTo(Cv::class); }
}
