<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Source extends Model
{
    protected $fillable = ['key', 'name', 'status', 'enabled', 'poll_interval_minutes', 'min_request_gap_seconds', 'attribution_text', 'terms_url'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'last_success_at' => 'datetime', 'last_attempt_at' => 'datetime'];
    }
}
