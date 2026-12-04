<?php

namespace App\Livewire\Candidate;

use App\Models\CandidateProfile;
use App\Models\JobMatch;
use App\Models\Skill;
use App\Services\Matching\MatchService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One page for everything the matcher uses. Saving re-scores right away (inside the request when the job table is small). */
#[Layout('layouts.app')]
class MatchTuning extends Component
{
    public string $target_titles = '';
    public string $skills_text = '';
    public ?string $target_seniority = null;
    public string $preferred_countries = '';
    public string $preferred_cities = '';
    public ?string $remote_preference = null;
    public ?string $expected_salary = null;
    public ?string $salary_currency = null;
    public ?string $salary_floor_period = null;
    public bool $saved = false;
    public ?string $state = null;

    private function profile(): CandidateProfile
    {
        return CandidateProfile::firstOrCreate(['user_id' => Auth::id()], ['full_name' => (string) Auth::user()->name]);
    }

    public function mount(): void
    {
        $p = $this->profile()->load(['preferences', 'skills']);
        $pr = $p->preferences;
        $this->target_titles = implode(', ', (array) ($pr?->target_titles ?? []));
        $this->skills_text = $p->skills->pluck('name')->implode(', ');
        $this->target_seniority = $pr?->target_seniority === null ? null : (string) $pr->target_seniority;
        $this->preferred_countries = implode(', ', (array) ($pr?->preferred_countries ?? []));
        $this->preferred_cities = implode(', ', (array) ($pr?->preferred_cities ?? []));
        $this->remote_preference = $p->remote_preference;
        $this->expected_salary = $p->expected_salary ? (string) (int) $p->expected_salary : null;
        $this->salary_currency = $p->salary_currency;
        $this->salary_floor_period = $pr?->salary_floor_period;
    }

    protected function rules(): array
    {
        return [
            'target_titles' => 'nullable|string|max:500',
            'skills_text' => 'nullable|string|max:2000',
            'target_seniority' => ['nullable', Rule::in(['0', '1', '2', '3', '4', '5'])],
            'preferred_countries' => 'nullable|string|max:500',
            'preferred_cities' => 'nullable|string|max:500',
            'remote_preference' => ['nullable', Rule::in(CandidateProfile::REMOTE_OPTIONS)],
            'expected_salary' => 'nullable|integer|min:0|max:100000000',
            'salary_currency' => 'nullable|alpha|size:3',
            'salary_floor_period' => ['nullable', Rule::in(['hour', 'month', 'year'])],
        ];
    }

    private static function list(string $csv): array
    {
        return collect(preg_split('/[,\n]+/', $csv))->map(fn ($v) => trim($v))->filter()->unique()->values()->all();
    }

    public function save(): void
    {
        $this->validate();
        $p = $this->profile();
        DB::transaction(function () use ($p) {
            $p->update(['remote_preference' => $this->remote_preference ?: null, 'expected_salary' => $this->expected_salary ?: null, 'salary_currency' => $this->salary_currency ? strtoupper($this->salary_currency) : null]);
            $p->preferences()->updateOrCreate([], [
                'target_titles' => array_slice(self::list($this->target_titles), 0, 10),
                'target_seniority' => $this->target_seniority === null || $this->target_seniority === '' ? null : (int) $this->target_seniority,
                'preferred_countries' => self::list($this->preferred_countries),
                'preferred_cities' => self::list($this->preferred_cities),
                'salary_floor_period' => $this->salary_floor_period ?: null,
            ]);
            $ids = collect(self::list($this->skills_text))->take(100)->mapWithKeys(fn ($n) => [Skill::findOrCreateByName($n)->id => []])->all();
            $p->skills()->sync($ids);
        });
        $this->state = MatchService::refresh(Auth::user());
        $this->saved = true;
    }

    public function render()
    {
        $uid = Auth::id();
        $row = JobMatch::where('user_id', $uid)->join('jobs', 'jobs.id', '=', 'job_matches.job_id')->where('jobs.status', 'active')
            ->selectRaw('count(*) as total, sum(job_matches.score >= 70) as high, sum(job_matches.score >= 50 and job_matches.score < 70) as mid, sum(job_matches.score >= 30 and job_matches.score < 50) as low')->first();

        return view('livewire.candidate.match-tuning', ['bands' => ['total' => (int) $row->total, 'high' => (int) $row->high, 'mid' => (int) $row->mid, 'low' => (int) $row->low],
            'levels' => \App\Services\Matching\MatchEngine::LEVELS, 'remoteOptions' => CandidateProfile::REMOTE_OPTIONS]);
    }
}
