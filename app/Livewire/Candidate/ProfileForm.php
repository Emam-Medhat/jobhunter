<?php

namespace App\Livewire\Candidate;

use App\Models\CandidateProfile;
use App\Models\ProfileRecommendation;
use App\Models\SkillEndorsement;
use App\Models\Language;
use App\Models\Skill;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class ProfileForm extends Component
{
    use WithFileUploads;

    /** Where avatars and cover images go. Local public disk: no external media service is configured yet. */
    public const MEDIA_DISK = 'public';
    public array $form = [];
    public string $preferred_countries = '';
    public string $preferred_employment_types = '';   // comma separated: full_time, part_time, contract, internship, freelance
    public string $preferred_cities = '';
    public string $skills_text = '';
    public array $experiences = [];
    public array $educations = [];
    public array $certifications = [];
    public array $languages = []; // [language_id => proficiency]
    public array $projects = [];
    public array $publications = [];
    public array $awards = [];
    public array $volunteer = [];
    public string $about = '';
    public bool $public_profile = false;
    public string $slug = '';
    public $avatar = null;   // temporary upload
    public $cover = null;    // temporary upload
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
        $p = $this->profile()->load(['preferences', 'skills', 'experiences', 'educations', 'certifications', 'projects', 'languages',
            'publications', 'awards', 'volunteerExperiences']);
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

        // Public profile settings live on the user record.
        $user = Auth::user();
        $this->about = (string) ($user->profile_about ?? '');
        $this->public_profile = (bool) $user->profile_public;
        $this->slug = (string) ($user->profile_slug ?? '');
        $this->projects = $p->projects->map->only(['name', 'url', 'description'])->all();
        $this->publications = $p->publications->map->only(['title', 'publisher', 'url', 'published_on', 'description'])
            ->map(fn ($r) => array_merge($r, ['published_on' => $r['published_on']?->format('Y-m-d')]))->all();
        $this->awards = $p->awards->map->only(['title', 'issuer', 'awarded_on', 'description'])
            ->map(fn ($r) => array_merge($r, ['awarded_on' => $r['awarded_on']?->format('Y-m-d')]))->all();
        $this->volunteer = $p->volunteerExperiences->map->only(['organisation', 'role', 'started_on', 'ended_on', 'description'])
            ->map(fn ($r) => array_merge($r, ['started_on' => $r['started_on']?->format('Y-m-d'), 'ended_on' => $r['ended_on']?->format('Y-m-d')]))->all();
    }

    public function addExperience() { $this->experiences[] = ['title' => '', 'company' => '', 'location' => '', 'start_date' => null, 'end_date' => null, 'is_current' => false, 'description' => '']; }
    public function removeExperience(int $i) { unset($this->experiences[$i]); $this->experiences = array_values($this->experiences); }
    public function addEducation() { $this->educations[] = ['institution' => '', 'degree' => '', 'field_of_study' => '', 'start_year' => null, 'end_year' => null]; }
    public function removeEducation(int $i) { unset($this->educations[$i]); $this->educations = array_values($this->educations); }
    public function addCertification() { $this->certifications[] = ['name' => '', 'issuer' => '', 'credential_url' => '']; }
    public function removeCertification(int $i) { unset($this->certifications[$i]); $this->certifications = array_values($this->certifications); }
    public function addProject() { $this->projects[] = ['name' => '', 'url' => '', 'description' => '']; }
    public function removeProject(int $i) { unset($this->projects[$i]); $this->projects = array_values($this->projects); }
    public function addPublication() { $this->publications[] = ['title' => '', 'publisher' => '', 'url' => '', 'published_on' => null, 'description' => '']; }
    public function removePublication(int $i) { unset($this->publications[$i]); $this->publications = array_values($this->publications); }
    public function addAward() { $this->awards[] = ['title' => '', 'issuer' => '', 'awarded_on' => null, 'description' => '']; }
    public function removeAward(int $i) { unset($this->awards[$i]); $this->awards = array_values($this->awards); }
    public function addVolunteer() { $this->volunteer[] = ['organisation' => '', 'role' => '', 'started_on' => null, 'ended_on' => null, 'description' => '']; }
    public function removeVolunteer(int $i) { unset($this->volunteer[$i]); $this->volunteer = array_values($this->volunteer); }

    /** Recommendations are written by other people. The owner only decides whether one is shown. */
    public function acceptRecommendation(int $id): void { $this->setRecommendationStatus($id, ProfileRecommendation::ACCEPTED); }
    public function hideRecommendation(int $id): void { $this->setRecommendationStatus($id, ProfileRecommendation::HIDDEN); }

    private function setRecommendationStatus(int $id, string $status): void
    {
        // Scoped to the signed-in candidate's own profile: someone else's recommendation id is a 404.
        $profile = $this->profile();
        $rec = $profile->recommendations()->whereKey($id)->firstOrFail();
        $rec->update(['status' => $status]);
        AuditLogger::log('profile.recommendation_'.$status, $rec);
        $this->saved = true;
    }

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
            'projects.*.name' => 'required|string|max:190',
            'projects.*.url' => $url,
            'projects.*.description' => 'nullable|string|max:2000',
            'publications.*.title' => 'required|string|max:190',
            'publications.*.publisher' => 'nullable|string|max:190',
            'publications.*.url' => $url,
            'publications.*.published_on' => 'nullable|date',
            'publications.*.description' => 'nullable|string|max:2000',
            'awards.*.title' => 'required|string|max:190',
            'awards.*.issuer' => 'nullable|string|max:190',
            'awards.*.awarded_on' => 'nullable|date',
            'awards.*.description' => 'nullable|string|max:2000',
            'volunteer.*.organisation' => 'required|string|max:190',
            'volunteer.*.role' => 'nullable|string|max:190',
            'volunteer.*.started_on' => 'nullable|date',
            'volunteer.*.ended_on' => 'nullable|date|after_or_equal:volunteer.*.started_on',
            'volunteer.*.description' => 'nullable|string|max:2000',
            'about' => 'nullable|string|max:3000',
            'public_profile' => 'boolean',
            'slug' => ['nullable', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('users', 'profile_slug')->ignore(Auth::id())],
            'avatar' => 'nullable|image|mimes:jpeg,png,webp|max:2048',
            'cover' => 'nullable|image|mimes:jpeg,png,webp|max:4096',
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

            $profile->projects()->delete();
            $profile->projects()->createMany(collect($this->projects)->values()
                ->map(fn ($e, $i) => array_merge(collect($e)->map(fn ($v) => $v === '' ? null : $v)->all(), ['position' => $i]))->all());

            foreach (['publications', 'awards', 'volunteer'] as $section) {
                $rel = ['publications' => 'publications', 'awards' => 'awards', 'volunteer' => 'volunteerExperiences'][$section];
                $profile->{$rel}()->delete();
                $profile->{$rel}()->createMany(collect($this->{$section})->values()
                    ->map(fn ($row) => array_map(fn ($v) => $v === '' ? null : $v, $row))->all());
            }

            $langSync = collect($this->languages)->filter(fn ($lvl) => filled($lvl))
                ->filter(fn ($lvl, $id) => Language::whereKey($id)->exists())
                ->map(fn ($lvl) => ['proficiency' => $lvl])->all();
            $profile->languages()->sync($langSync);

            $profile->update(['completion_percent' => $profile->calculateCompletion()]);
        });

        $this->savePublicSettings();
        \App\Services\Matching\MatchService::refreshQuietly(Auth::user());   // scored now when cheap, no queue worker needed

        $this->saved = true;
    }

    /** Public profile settings and images. Kept out of the profile transaction: storage can fail on its own. */
    private function savePublicSettings(): void
    {
        $user = Auth::user();
        $wanted = trim(Str::lower($this->slug));
        $wasPublic = (bool) $user->profile_public;

        $user->forceFill([
            'profile_about' => $this->about !== '' ? $this->about : null,
            'profile_public' => $this->public_profile,
        ]);

        if ($wanted !== '' && $wanted !== $user->profile_slug) {
            $user->profile_slug = $wanted;
        }
        $user->save();

        // A public profile needs a link even when the user never typed one.
        if ($this->public_profile || filled($this->slug)) {
            $user->ensureProfileSlug();
        }

        foreach (['avatar' => 'avatars', 'cover' => 'covers'] as $prop => $dir) {
            if (! $this->{$prop}) {
                continue;
            }
            \App\Services\Media\ImageGuard::assertSafe($this->{$prop}, $prop);
            $old = $user->{$prop.'_path'};
            $path = $this->{$prop}->store($dir.'/'.$user->id, self::MEDIA_DISK);
            $user->forceFill([$prop.'_path' => $path])->save();
            if ($old && $old !== $path) {
                Storage::disk(self::MEDIA_DISK)->delete($old);
            }
        }

        $this->reset(['avatar', 'cover']);
        $this->slug = (string) $user->fresh()->profile_slug;

        if ($wasPublic !== $this->public_profile) {
            AuditLogger::log('profile.visibility_changed', $user, ['public' => $this->public_profile]);
        }
    }

    public function removeImage(string $which): void
    {
        abort_unless(in_array($which, ['avatar', 'cover'], true), 404);
        $user = Auth::user();
        $old = $user->{$which.'_path'};
        $user->forceFill([$which.'_path' => null])->save();
        if ($old) {
            Storage::disk(self::MEDIA_DISK)->delete($old);
        }
        $this->saved = true;
    }

    public function render()
    {
        $profile = Auth::user()->candidateProfile;
        $user = Auth::user();

        return view('livewire.candidate.profile-form', [
            'completion' => $profile?->calculateCompletion() ?? 0,
            'recommendations' => $profile
                ? $profile->recommendations()->with('author')->orderByRaw("status = 'pending' desc")->latest()->get()
                : collect(),
            'endorsementCounts' => $profile
                ? SkillEndorsement::where('candidate_profile_id', $profile->id)
                    ->join('skills', 'skills.id', '=', 'skill_endorsements.skill_id')
                    ->selectRaw('skills.name as name, count(*) as total')->groupBy('skills.name')
                    ->orderByDesc('total')->get()
                : collect(),
            'allLanguages' => Language::orderBy('name')->get(),
            'remoteOptions' => CandidateProfile::REMOTE_OPTIONS,
            'relocationOptions' => CandidateProfile::RELOCATION_OPTIONS,
            'englishLevels' => CandidateProfile::ENGLISH_LEVELS,
            'publicUrl' => $user->profile_slug ? route('profile.public', ['slug' => $user->profile_slug]) : null,
            'avatarUrl' => $user->avatar_path ? Storage::disk(self::MEDIA_DISK)->url($user->avatar_path) : null,
            'coverUrl' => $user->cover_path ? Storage::disk(self::MEDIA_DISK)->url($user->cover_path) : null,
        ]);
    }
}
