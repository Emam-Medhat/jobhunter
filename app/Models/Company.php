<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $fillable = ['name', 'tagline', 'about', 'specialties', 'cover_path', 'logo_path', 'owner_user_id', 'verified_at', 'claimed_at', 'normalized_name', 'website', 'country', 'city', 'industry', 'description', 'employee_count', 'founded_year', 'legal_name', 'entity_status', 'wikidata_qid', 'wikidata_enriched_at', 'lei', 'gleif_enriched_at', 'discovery_source', 'discovered_at', 'careers_url', 'ch_number', 'sec_cik', 'last_verified_at'];

    protected function casts(): array
    {
        return ['specialties' => 'array', 'verified_at' => 'datetime', 'claimed_at' => 'datetime', 'wikidata_enriched_at' => 'datetime', 'gleif_enriched_at' => 'datetime', 'last_verified_at' => 'datetime', 'discovered_at' => 'datetime'];
    }

    public function watches(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(\App\Models\CompanyWatch::class); }

    /** Followers are watchers: one relation for "follow this company", not two. */
    public function followers() { return $this->watches(); }

    public function followerCount(): int { return $this->watches()->count(); }

    public function activeJobsCount(): int { return $this->jobs()->where('status', 'active')->count(); }

    public function jobs() { return $this->hasMany(Job::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function members() { return $this->hasMany(EmployerMember::class); }
    public function isVerified(): bool { return $this->verified_at !== null; }
    public function careerPages() { return $this->hasMany(CompanyCareerPage::class); }
    public function sourceLinks() { return $this->hasMany(CompanySourceLink::class); }
}
