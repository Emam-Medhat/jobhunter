<?php

namespace App\Livewire\Candidate;

use App\Models\JobMatch;
use App\Services\Matching\MatchService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Matches extends Component
{
    use WithPagination;

    #[Url] public int $min = 0;
    #[Url] public bool $gulf_only = false;

    public function updated($name): void { if ($name !== 'page') { $this->resetPage(); } }

    public function render()
    {
        $user = Auth::user();
        $status = MatchService::ensureFresh($user);
        $q = JobMatch::query()->where('job_matches.user_id', $user->id)->join('jobs', 'jobs.id', '=', 'job_matches.job_id')->where('jobs.status', 'active')
            ->where('job_matches.score', '>=', max(0, min(100, $this->min)));
        if ($this->gulf_only) { $q->whereIn('jobs.country', \App\Services\Jobs\JobSearch::GULF_EGYPT); }
        $rows = $q->orderByDesc('job_matches.score')->orderByDesc('jobs.published_at')->select('job_matches.*')->with('job')->paginate(20);

        return view('livewire.candidate.matches', ['rows' => $rows, 'status' => $status]);
    }
}
