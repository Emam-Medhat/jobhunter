<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CandidateProfile extends Model
{
    use HasFactory, SoftDeletes;

    public const REMOTE_OPTIONS = ['remote', 'hybrid', 'onsite', 'any'];
    public const RELOCATION_OPTIONS = ['yes', 'no', 'maybe'];
    public const ENGLISH_LEVELS = ['none', 'basic', 'intermediate', 'advanced', 'fluent', 'native'];

    protected $fillable = [
        'user_id', 'full_name', 'email', 'phone', 'current_country', 'current_city', 'nationality',
        'headline', 'years_of_experience', 'current_position', 'expected_salary', 'salary_currency',
        'remote_preference', 'relocation_preference', 'work_authorization', 'requires_visa_sponsorship',
        'english_proficiency', 'portfolio_url', 'github_url', 'linkedin_url', 'completion_percent',
    ];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'work_authorization' => 'encrypted',
            'requires_visa_sponsorship' => 'boolean',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function preferences(): HasOne { return $this->hasOne(CandidatePreference::class); }
    public function experiences(): HasMany { return $this->hasMany(CandidateExperience::class)->orderByDesc('start_date'); }
    public function educations(): HasMany { return $this->hasMany(CandidateEducation::class); }
    public function certifications(): HasMany { return $this->hasMany(Certification::class); }
    public function publications(): HasMany { return $this->hasMany(CandidatePublication::class); }
    public function awards(): HasMany { return $this->hasMany(CandidateAward::class); }
    public function volunteerExperiences(): HasMany { return $this->hasMany(CandidateVolunteerExperience::class); }
    public function recommendations(): HasMany { return $this->hasMany(ProfileRecommendation::class); }
    public function endorsements(): HasMany { return $this->hasMany(SkillEndorsement::class); }
    public function projects(): HasMany { return $this->hasMany(CandidateProject::class)->orderBy('position'); }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'candidate_skills')->withPivot(['level', 'years'])->withTimestamps();
    }

    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class, 'candidate_languages')->withPivot('proficiency')->withTimestamps();
    }

    /** Percentage of key profile fields that are filled. */
    public function calculateCompletion(): int
    {
        $fields = ['full_name', 'email', 'current_country', 'current_city', 'headline', 'years_of_experience',
            'current_position', 'remote_preference', 'english_proficiency'];
        $filled = collect($fields)->filter(fn ($f) => filled($this->{$f}))->count();
        $parts = count($fields) + 4;
        $filled += $this->skills()->exists() ? 1 : 0;
        $filled += $this->experiences()->exists() ? 1 : 0;
        $filled += $this->educations()->exists() ? 1 : 0;
        $filled += \App\Models\Cv::where('user_id', $this->user_id)->exists() ? 1 : 0;

        return (int) round($filled / $parts * 100);
    }
}
