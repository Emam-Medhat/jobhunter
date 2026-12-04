<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedSearch extends Model
{
    public const FREQUENCIES = ['off', 'daily', 'weekly'];
    public const PER_USER_LIMIT = 10;

    protected $fillable = ['user_id', 'name', 'filters', 'frequency', 'last_sent_at'];

    protected $casts = ['filters' => 'array', 'last_sent_at' => 'datetime', 'last_import_alert_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Human-readable one-line summary of the stored filters. */
    public function summary(): string
    {
        $parts = [];
        $f = $this->filters ?? [];
        foreach (['q', 'country', 'city', 'employment_type', 'experience_level', 'company'] as $k) {
            if (! empty($f[$k])) { $parts[] = $f[$k]; }
        }
        if (! empty($f['remote'])) { $parts[] = 'Remote only'; }
        if (! empty($f['gulf_only'])) { $parts[] = 'Gulf & Egypt only'; }
        if (! empty($f['salary_min'])) { $parts[] = 'Min salary '.$f['salary_min']; }

        return $parts ? implode(' · ', $parts) : 'All jobs';
    }

    /** /jobs URL with these filters applied (the Jobs component reads them from the query string). */
    public function url(): string
    {
        $q = array_filter($this->filters ?? [], fn ($v) => $v !== '' && $v !== null && $v !== false);
        unset($q['sort']);

        return url('/jobs'.($q ? '?'.http_build_query($q) : ''));
    }
}
