<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourceJobRecord extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['raw_payload' => 'array', 'source_published_at' => 'datetime', 'source_updated_at' => 'datetime', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function job(): BelongsTo { return $this->belongsTo(Job::class); }
    public function source(): BelongsTo { return $this->belongsTo(Source::class); }
}
