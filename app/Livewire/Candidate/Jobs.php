<?php

namespace App\Livewire\Candidate;

use App\Models\Job;
use App\Models\JobUserState;
use App\Models\SavedSearch;
use App\Services\Jobs\JobSearch;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Jobs extends Component
{
    use WithPagination;

    #[Url] public string $q = '';
    #[Url] public string $country = '';
    #[Url] public string $city = '';
    #[Url] public bool $gulf_only = false;   // default: All Jobs
    #[Url] public bool $remote = false;
    #[Url] public string $employment_type = '';
    #[Url] public string $experience_level = '';
    #[Url] public string $salary_min = '';
    #[Url] public string $company = '';
    #[Url] public string $source = '';
    #[Url] public string $sort = 'newest';
    #[Url] public string $view = 'all';   // all | saved | favorites | applied

    public string $saveName = '';
    public string $saveFrequency = 'daily';
    public ?string $saveMessage = null;

    /** Phase L: save the current filter set as a named search with an optional alert frequency. */
    public function saveSearch(): void
    {
        $this->validate([
            'saveName' => 'required|string|min:3|max:80',
            'saveFrequency' => 'in:off,daily,weekly',
        ], [], ['saveName' => 'name']);
        if (SavedSearch::where('user_id', Auth::id())->count() >= SavedSearch::PER_USER_LIMIT) {
            $this->saveMessage = __('You have reached the limit of :n saved searches.', ['n' => SavedSearch::PER_USER_LIMIT]);
            return;
        }
        SavedSearch::create([
            'user_id' => Auth::id(),
            'name' => trim($this->saveName),
            'filters' => $this->only(['q', 'country', 'city', 'remote', 'gulf_only', 'employment_type', 'experience_level', 'salary_min', 'company', 'source', 'sort']),
            'frequency' => $this->saveFrequency,
        ]);
        $this->reset(['saveName']);
        $this->saveMessage = __('Search saved. Alerts only list jobs that arrive after the previous alert.');
    }

    public function updated($name): void
    {
        if ($name !== 'page') { $this->resetPage(); }
    }

    public function resetFilters(): void
    {
        $this->reset(['q', 'country', 'city', 'remote', 'gulf_only', 'employment_type', 'experience_level', 'salary_min', 'company', 'source']);
        $this->sort = 'newest';
        $this->resetPage();
    }

    public function toggle(int $jobId, string $what): void
    {
        abort_unless(in_array($what, ['saved', 'favorite', 'applied'], true), 422);
        Job::findOrFail($jobId);
        $s = JobUserState::firstOrCreate(['user_id' => Auth::id(), 'job_id' => $jobId]);
        if ($what === 'applied') {
            $s->applied_at = $s->applied_at ? null : now();
        } else {
            $s->$what = ! $s->$what;
        }
        $s->save();
    }

    public function render()
    {
        $uid = Auth::id();
        $query = JobSearch::query($this->only(['q', 'country', 'city', 'remote', 'gulf_only', 'employment_type', 'experience_level', 'salary_min', 'company', 'source', 'sort']));
        $views = ['saved' => 'saved', 'favorites' => 'favorite'];
        if (isset($views[$this->view])) {
            $col = $views[$this->view];
            $query->whereExists(fn ($e) => $e->selectRaw('1')->from('job_user_states as u')->whereColumn('u.job_id', 'jobs.id')->where('u.user_id', $uid)->where("u.$col", true));
        } elseif ($this->view === 'applied') {
            $query->whereExists(fn ($e) => $e->selectRaw('1')->from('job_user_states as u')->whereColumn('u.job_id', 'jobs.id')->where('u.user_id', $uid)->whereNotNull('u.applied_at'));
        }
        $jobs = $query->with(['records.source'])->paginate(20);
        $states = JobUserState::where('user_id', $uid)->whereIn('job_id', $jobs->pluck('id'))->get()->keyBy('job_id');

        // A brand new install has an empty catalogue: say so plainly instead of "no jobs match".
        $catalogueEmpty = Job::query()->count() === 0;
        $isStaff = (bool) Auth::user()?->isStaff();

        return view('livewire.candidate.jobs', ['jobs' => $jobs, 'states' => $states, 'options' => JobSearch::options(), 'catalogueEmpty' => $catalogueEmpty, 'isStaff' => $isStaff]);
    }
}
