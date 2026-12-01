<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Job extends Model
{
    use SoftDeletes;

    protected $table = 'jobs';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'first_discovered_at' => 'datetime', 'last_seen_at' => 'datetime', 'expired_at' => 'datetime'];
    }

    public function records(): HasMany { return $this->hasMany(SourceJobRecord::class); }
}
