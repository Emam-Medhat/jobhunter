<?php

namespace App\Livewire\Candidate;

use App\Models\CandidateProfile;
use App\Models\Language;
use App\Models\Skill;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ProfileForm extends Component
{
    public array $form = [];
    public string $preferred_countries = '';
    public string $preferred_employment_types = '';   // comma separated: full_time, part_time, contract, internship, freelance
    public string $preferred_cities = '';
    public string $skills_text = '';
    public array $experiences = [];
    public array $educations = [];
    public array $certifications = [];
    public array $languages = []; // [language_id => proficiency]
    public bool $saved = false;

    private function profile(): CandidateProfile
    {
        // Always resolve from the authenticated user: a client can never choose another candidate's profile.
        $profile = Auth::user()->candidateProfile ?? CandidateProfile::create(['user_id' => Auth::id()]);
        $this->authorize('update', $profile);

        return $profile;
    }

    public function mount()
    {
        $p = $this->profile()->load(['preferences', 'skills', 'experiences', 'educations', 'certifications', 'languages']);
        $this->form = $p->only(['full_name', 'email', 'phone', 'current_country', 'current_city', 'nationality', 'headline',
            'years_of_experience', 'current_position', 'expected_salary', 'salary_currency', 'remote_preference',
            'relocation_preference', 'work_authorization', 'requires_visa_sponsorship', 'english_proficiency',
            'portfolio_url', 'github_url', 'linkedin_url']);
        $this->preferred_countries = implode(', ', $p->preferences?->preferred_countries ?? []);
        $this->preferred_cities = implode(', ', $p->preferences?->preferred_cities ?? []);
        $this->preferred_employment_types = implode(', ', $p->preferences?->preferred_employment_types ?? []);
        $this->skills_text = $p->skills->pluck('name')->implode(', ');
        $this->experiences = $p->experiences->map->only(['title', 'company', 'location', 'start_date', 'end_date', 'is_current', 'description'])
            ->map(fn ($e) => array_merge($e, ['start_date' => $e['start_date']?->format('Y-m-d'), 'end_date' => $e['end_date']?->format('Y-m-d')]))->all();
        $this->educations = $p->educations->map->only(['institution', 'degree', 'field_of_study', 'start_year', 'end_year'])->all();
        $this->certifications = $p->certifications->map->only(['name', 'issuer', 'credential_url'])->all();
        $this->languages = $p->languages->mapWithKeys(fn ($l) => [$l->id => $l->pivot->proficiency])->all();
    }

    public function addExperience() { $this->experiences[] = ['title' => '', 'company' => '', 'location' => '', 'start_date' => null, 'end_date' => null, 'is_current' => false, 'description' => '']; }
    public function removeExperience(int $i) { unset($this->experiences[$i]); $this->experiences = array_values($this->experiences); }
    public function addEducation() { $this->educations[] = ['institution' => '', 'degree' => '', 'field_of_study' => '', 'start_year' => null, 'end_year' => null]; }
    public function removeEducation(int $i) { unset($this->educations[$i]); $this->educations = array_values($this->educations); }
    public function addCertification() { $this->certifications[] = ['name' => '', 'issuer' => '', 'credential_url' => '']; }
    public function removeCertification(int $i) { unset($this->certifications[$i]); $this->certifications = array_values($this->certifications); }

    protected function rules(): array
    {
        $url = ['nullable', 'url:http,https', 'max:500'];

        return [
            'form.full_name' => 'required|string|max:190',
            'form.email' => 'required|email|max:190',
            'form.phone' => 'nullable|string|max:40',
            'form.current_country' => 'nullable|string|max:100',
            'form.current_city' => 'nullable|string|max:100',
            'form.nationality' => 'nullable|string|max:100',
            'form.headline' => 'nullable|string|max:190',
            'form.years_of_experience' => 'nullable|integer|min:0|max:70',
            'form.current_position' => 'nullable|string|max:190',
            'form.expected_salary' => 'nullable|integer|min:0|max:100000000',
            'form.salary_currency' => 'nullable|alpha|size:3',
            'form.remote_preference' => ['nullable', Rule::in(CandidateProfile::REMOTE_OPTIONS)],
            'form.relocation_preference' => ['nullable', Rule::in(CandidateProfile::RELOCATION_OPTIONS)],
            'form.work_authorization' => 'nullable|string|max:500',
            'form.requires_visa_sponsorship' => 'boolean',
            'form.english_proficiency' => ['nullable', Rule::in(CandidateProfile::ENGLISH_LEVELS)],
            'form.portfolio_url' => $url,
            'form.github_url' => $url,
            'form.linkedin_url' => $url,
            'preferred_countries' => 'nullable|string|max:500',
            'preferred_employment_types' => 'nullable|string|max:200',
            'preferred_cities' => 'nullable|string|max:500',
            'skills_text' => 'nullable|string|max:2000',
            'experiences.*.title' => 'required|string|max:190',
            'experiences.*.company' => 'required|string|max:190',
            'experiences.*.location' => 'nullable|string|max:190',
            'experiences.*.start_date' => 'nullable|date',
            'experiences.*.end_date' => 'nullable|date|after_or_equal:experiences.*.start_date',
            'experiences.*.is_current' => 'boolean',
            'experiences.*.description' => 'nullable|string|max:5000',
            'educations.*.institution' => 'required|string|max:190',
            'educations.*.degree' => 'nullable|string|max:190',
            'educations.*.field_of_study' => 'nullable|string|max:190',
            'educations.*.start_year' => 'nullable|integer|min:1950|max:2100',
            'educations.*.end_year' => 'nullable|integer|min:1950|max:2100',
            'certifications.*.name' => 'required|string|max:190',
            'certifications.*.issuer' => 'nullable|string|max:190',
            'certifications.*.credential_url' => $url,
            'languages.*' => ['nullable', Rule::in(CandidateProfile::ENGLISH_LEVELS)],
        ];
    }

    private static function list(string $csv): array
    {
        return collect(explode(',', $csv))->map(fn ($v) => trim($v))->filter()->unique()->values()->all();
    }

    public function save()
    {
        $this->validate();
        $profile = $this->profile();

        DB::transaction(function () use ($profile) {
            $profile->update(collect($this->form)->map(fn ($v) => $v === '' ? null : $v)->all());

            $profile->preferences()->updateOrCreate([], [
                'preferred_countries' => self::list($this->preferred_countries),
                'preferred_cities' => self::list($this->preferred_cities),
                'preferred_employment_types' => array_values(array_intersect(array_map(fn ($x) => str_replace('-', '_', strtolower($x)), self::list($this->preferred_employment_types)), ['full_time', 'part_time', 'contract', 'internship', 'freelance'])),
            ]);

            $skillIds = collect(self::list($this->skills_text))->take(100)
                ->mapWithKeys(fn ($n) => [Skill::findOrCreateByName($n)->id => []])->all();
            $profile->skills()->sync($skillIds);

            $profile->experiences()->delete();
            $profile->experiences()->createMany(collect($this->experiences)->map(fn ($e) => collect($e)->map(fn ($v) => $v === '' ? null : $v)->all())->all());
            $profile->educations()->delete();
            $profile->educations()->createMany(collect($this->educations)->map(fn ($e) => collect($e)->map(fn ($v) => $v === '' ? null : $v)->all())->all());
            $profile->certifications()->delete();
            $profile->certifications()->createMany(collect($this->certifications)->map(fn ($e) => collect($e)->map(fn ($v) => $v === '' ? null : $v)->all())->all());

            $langSync = collect($this->languages)->filter(fn ($lvl) => filled($lvl))
                ->filter(fn ($lvl, $id) => Language::whereKey($id)->exists())
                ->map(fn ($lvl) => ['proficiency' => $lvl])->all();
            $profile->languages()->sync($langSync);

            $profile->update(['completion_percent' => $profile->calculateCompletion()]);
        });

        $this->saved = true;
    }

    public function render()
    {
        $profile = Auth::user()->candidateProfile;

        return view('livewire.candidate.profile-form', [
            'completion' => $profile?->calculateCompletion() ?? 0,
            'allLanguages' => Language::orderBy('name')->get(),
            'remoteOptions' => CandidateProfile::REMOTE_OPTIONS,
            'relocationOptions' => CandidateProfile::RELOCATION_OPTIONS,
            'englishLevels' => CandidateProfile::ENGLISH_LEVELS,
        ]);
    }
}
