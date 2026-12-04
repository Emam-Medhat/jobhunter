<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use App\Models\Job;
use App\Models\JobMatch;
use App\Models\JobUserState;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\Jobs\JobSearch;
use Illuminate\Support\Facades\Artisan;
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

    public ?string $importMessage = null;

    /** Start of the "new since your last visit" window, fixed when the page loads (null on a first visit). */
    public ?string $newSince = null;

    /** A visit is a page load more than 30 minutes after the previous one, so reloads do not empty the strip. */
    public function mount(): void
    {
        $u = Auth::user();
        if (! $u) { return; }
        if (! $u->jobs_last_visit_at || $u->jobs_last_visit_at->lt(now()->subMinutes(30))) {
            $u->forceFill(['jobs_prev_visit_at' => $u->jobs_last_visit_at, 'jobs_last_visit_at' => now()])->save();
        }
        $this->newSince = $u->jobs_prev_visit_at?->toDateTimeString();
    }

    /** @return array{since:?string,count:int} */
    private function sinceLastVisit(): array
    {
        if (! $this->newSince) { return ['since' => null, 'count' => 0]; }
        $count = JobSearch::query($this->only(['q', 'country', 'city', 'remote', 'gulf_only', 'employment_type', 'experience_level', 'salary_min', 'company', 'source']))
            ->where('jobs.first_discovered_at', '>', $this->newSince)->count();

        return ['since' => $this->newSince, 'count' => $count];
    }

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
            $this->saveMessage = trans_choice('You have reached the limit of :count saved search.|You have reached the limit of :count saved searches.', SavedSearch::PER_USER_LIMIT, ['count' => SavedSearch::PER_USER_LIMIT]);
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

    /** Set when the candidate marks an employer-posted job while their profile is private: the employer then sees only a number. */
    public bool $privateNotice = false;

    public function toggle(int $jobId, string $what): void
    {
        abort_unless(in_array($what, ['saved', 'favorite', 'applied'], true), 422);
        $job = Job::findOrFail($jobId);
        $s = JobUserState::firstOrCreate(['user_id' => Auth::id(), 'job_id' => $jobId]);
        if ($what === 'applied') {
            $s->applied_at = $s->applied_at ? null : now();
            $tracker = \App\Services\Applications\ApplicationTracker::class;
            $this->privateNotice = $s->applied_at && $job->posted_by_user_id && ! Auth::user()->profile_public;
            $s->applied_at ? $tracker::markApplied(Auth::user(), $job) : $tracker::unmarkApplied(Auth::user(), $job);
        } else {
            $s->$what = ! $s->$what;
        }
        $s->save();
    }

    /** Real counts only. A card whose data is absent is not rendered at all - no invented figures. */
    private function stats(): array
    {
        $out = [];
        $jobs = Job::query()->where('status', 'active')->count();
        if ($jobs > 0) {
            $out[] = ['key' => 'jobs', 'label' => __('Active jobs'), 'value' => $jobs, 'icon' => 'briefcase'];
        }
        $companies = Company::query()->count();
        if ($companies > 0) {
            $out[] = ['key' => 'companies', 'label' => __('Companies'), 'value' => $companies, 'icon' => 'globe'];
        }
        $matches = JobMatch::query()->where('user_id', Auth::id())->count();
        if ($matches > 0) {
            $out[] = ['key' => 'matches', 'label' => __('Your matches'), 'value' => $matches, 'icon' => 'star'];
        }
        if (Auth::user()?->isStaff()) {
            $users = User::query()->count();
            if ($users > 0) {
                $out[] = ['key' => 'users', 'label' => __('Users'), 'value' => $users, 'icon' => 'users'];
            }
        }

        return $out;
    }

    /** Super admins can start the first real import here. Aggregators only: fast, real, and safe inside a request. */
    public function runFirstImport(): void
    {
        abort_unless(Auth::user()?->hasRole(User::ROLE_SUPER_ADMIN), 403);
        if (Job::query()->count() > 0) {
            $this->importMessage = __('The catalogue already has jobs. Re-run the import from the terminal: php artisan jobs:first-import');

            return;
        }
        $before = Job::query()->count();
        Artisan::call('jobs:first-import', ['--boards' => 0]);
        $after = Job::query()->count();
        $this->importMessage = $after > $before
            ? trans_choice('Imported :count real job from Remote OK and Remotive. For the company boards run php artisan jobs:first-import --boards=24 in the terminal.|Imported :count real jobs from Remote OK and Remotive. For the company boards run php artisan jobs:first-import --boards=24 in the terminal.', $after - $before, ['count' => $after - $before])
            : __('The import wrote nothing. Check /admin/source-health for the reason.');
        $this->resetPage();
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

        return view('livewire.candidate.jobs', ['visit' => $this->sinceLastVisit(), 'jobs' => $jobs, 'states' => $states, 'options' => JobSearch::options(), 'catalogueEmpty' => $catalogueEmpty, 'isStaff' => $isStaff, 'stats' => $this->stats()]);
    }
}
