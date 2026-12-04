<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Source extends Model
{
    protected $fillable = ['key', 'name', 'status', 'enabled', 'public_visible', 'poll_interval_minutes', 'min_request_gap_seconds', 'attribution_text', 'terms_url', 'max_requests_per_day', 'limit_basis', 'limit_note', 'credentials_status', 'redistributable'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'public_visible' => 'boolean', 'redistributable' => 'boolean', 'last_success_at' => 'datetime', 'last_attempt_at' => 'datetime', 'retry_after_until' => 'datetime', 'backfill_updated_at' => 'datetime', 'backfill_started_at' => 'datetime'];
    }

    public function careerPages(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(CompanyCareerPage::class); }

    /** Why this source cannot be enabled right now, or null when it can. */
    public function enableBlocker(): ?string
    {
        if ($this->status === 'approval_required') { return 'Needs written approval or official access first.'; }
        if ($this->credentials_status === 'missing') { return 'Credentials are missing.'; }
        if ($this->status !== 'working') { return 'No verified real fetch and database write yet.'; }
        if (in_array($this->key, ['greenhouse', 'lever'], true) && ! $this->careerPages()->where('approved', true)->exists()) { return 'No user-approved company board.'; }

        return null;
    }

    public function nextRunAt(): ?\Illuminate\Support\Carbon
    {
        if (! $this->enabled) { return null; }
        $t = $this->last_attempt_at ? $this->last_attempt_at->copy()->addMinutes($this->poll_interval_minutes) : now();
        if ($this->retry_after_until && $this->retry_after_until->gt($t)) { $t = $this->retry_after_until; }

        return $t->lt(now()) ? now() : $t;
    }
}
