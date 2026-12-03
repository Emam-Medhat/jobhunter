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
        return ['published_at' => 'datetime', 'first_discovered_at' => 'datetime', 'last_seen_at' => 'datetime', 'expired_at' => 'datetime', 'quality_details' => 'array', 'completeness_details' => 'array', 'salary_fx_date' => 'date', 'remote_eligibility_at' => 'datetime', 'quality_scored_at' => 'datetime', 'salary_normalized_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Keep the derived columns in step with the posting on every save (ingest, edit, tests). Source fields are never touched.
        static::saving(function (Job $j) {
            if (! $j->exists || $j->isDirty(\App\Services\Jobs\JobIntelligence::INPUTS) || $j->quality_scored_at === null) {
                foreach (\App\Services\Jobs\JobIntelligence::attributes($j) as $k => $v) { $j->setAttribute($k, in_array($k, ["quality_details", "completeness_details"], true) && is_string($v) ? json_decode($v, true) : $v); }
            }
        });
    }

    public function records(): HasMany { return $this->hasMany(SourceJobRecord::class); }
    public function company() { return $this->belongsTo(Company::class); }
    public function postedBy() { return $this->belongsTo(User::class, 'posted_by_user_id'); }
    public function isEmployerPosted(): bool { return $this->posted_by_user_id !== null; }
}
