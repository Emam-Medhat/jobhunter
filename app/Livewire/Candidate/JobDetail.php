<?php

namespace App\Livewire\Candidate;

use App\Models\Job;
use App\Models\JobUserState;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class JobDetail extends Component
{
    public Job $job;

    public function mount(Job $job): void
    {
        $this->job = $job;
    }

    /** Set when the candidate marks an employer-posted job while their profile is private: the employer then sees only a number. */
    public bool $privateNotice = false;

    public function toggle(string $what): void
    {
        abort_unless(in_array($what, ['saved', 'favorite', 'applied'], true), 422);
        $s = JobUserState::firstOrCreate(['user_id' => Auth::id(), 'job_id' => $this->job->id]);
        if ($what === 'applied') {
            $s->applied_at = $s->applied_at ? null : now();
            $tracker = \App\Services\Applications\ApplicationTracker::class;
            $this->privateNotice = $s->applied_at && $this->job->posted_by_user_id && ! Auth::user()->profile_public;
            $s->applied_at ? $tracker::markApplied(Auth::user(), $this->job) : $tracker::unmarkApplied(Auth::user(), $this->job);
        } else { $s->$what = ! $s->$what; }
        $s->save();
    }

    public ?string $trackMessage = null;

    /** Adds this job to the user's own tracker. Records only; nothing is sent to the employer. */
    public function track(): void
    {
        $a = \App\Services\Applications\ApplicationTracker::fromJob(Auth::user(), $this->job);
        $this->trackMessage = __('In your applications as :stage.', ['stage' => __(\App\Models\Application::STAGES[$a->stage])]);
    }

    public function render()
    {
        $similar = \App\Models\Job::query()
            ->where('status', 'active')
            ->where('id', '!=', $this->job->id)
            ->when($this->job->company_id, fn ($q) => $q->where('company_id', $this->job->company_id))
            ->orderByDesc('last_seen_at')
            ->limit(4)
            ->get(['id', 'title', 'company_name', 'location', 'workplace_type']);

        return view('livewire.candidate.job-detail', [
            'records' => $this->job->records()->with('source')->orderBy('first_seen_at')->get(),
            'state' => JobUserState::where('user_id', Auth::id())->where('job_id', $this->job->id)->first(),
            'match' => \App\Models\JobMatch::where('user_id', Auth::id())->where('job_id', $this->job->id)->first(),
            'similar' => $similar,
        ]);
    }
}
