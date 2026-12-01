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

    public function toggle(string $what): void
    {
        abort_unless(in_array($what, ['saved', 'favorite', 'applied'], true), 422);
        $s = JobUserState::firstOrCreate(['user_id' => Auth::id(), 'job_id' => $this->job->id]);
        if ($what === 'applied') { $s->applied_at = $s->applied_at ? null : now(); } else { $s->$what = ! $s->$what; }
        $s->save();
    }

    public function render()
    {
        return view('livewire.candidate.job-detail', [
            'records' => $this->job->records()->with('source')->orderBy('first_seen_at')->get(),
            'state' => JobUserState::where('user_id', Auth::id())->where('job_id', $this->job->id)->first(),
        ]);
    }
}
