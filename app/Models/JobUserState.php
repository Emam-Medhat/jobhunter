<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobUserState extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['saved' => 'boolean', 'favorite' => 'boolean', 'applied_at' => 'datetime'];
    }

    public function job() { return $this->belongsTo(Job::class); }
}
