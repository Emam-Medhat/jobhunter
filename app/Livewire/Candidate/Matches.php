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

    public ?string $aiMessage = null;

    public function rerank(): void
    {
        $this->aiMessage = null;
        $cv = \App\Services\Ai\AiTasks::defaultCv(Auth::user());
        if (! $cv) { $this->aiMessage = 'Upload a CV first.'; return; }
        try {
            $r = \App\Services\Ai\AiTasks::request(Auth::user(), 'rerank', $cv);
            if ($r->status === 'not_configured') { $this->aiMessage = 'AI is not set up on this server yet.'; }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->aiMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function updated($name): void { if ($name !== 'page') { $this->resetPage(); } }

    public function render()
    {
        $user = Auth::user();
        $status = MatchService::ensureFresh($user);
        $stalled = \App\Support\Waiting::stalledKey('matches-waiting:'.$user->id, $status === 'computing');
        $q = JobMatch::query()->where('job_matches.user_id', $user->id)->join('jobs', 'jobs.id', '=', 'job_matches.job_id')->where('jobs.status', 'active')
            ->where('job_matches.score', '>=', max(0, min(100, $this->min)));
        if ($this->gulf_only) { $q->whereIn('jobs.country', \App\Services\Jobs\JobSearch::GULF_EGYPT); }
        $rows = $q->orderByDesc('job_matches.score')->orderByDesc('jobs.published_at')->select('job_matches.*')->with('job')->paginate(20);

        $cv = \App\Services\Ai\AiTasks::defaultCv($user);
        $ids = $cv ? \App\Models\JobMatch::where('job_matches.user_id', $user->id)->join('jobs', 'jobs.id', '=', 'job_matches.job_id')->where('jobs.status', 'active')->orderByDesc('job_matches.score')->orderBy('jobs.id')->limit(\App\Services\Ai\AiTasks::RERANK_MAX)->pluck('jobs.id')->map(fn ($i) => (int) $i)->all() : [];
        $ai = ($cv && count($ids) >= 2) ? \App\Services\Ai\AiTasks::existing($user, 'rerank', $cv, null, '', $ids) : null;
        $aiJobs = $ai?->status === 'ok' ? \App\Models\Job::whereIn('id', array_column($ai->result['order'], 'job_id'))->get()->keyBy('id') : collect();

        return view('livewire.candidate.matches', ['stalled' => $stalled, 'rows' => $rows, 'status' => $status, 'ai' => $ai, 'aiJobs' => $aiJobs, 'aiConfigured' => \App\Services\Ai\AiManager::configured(), 'canRerank' => count($ids) >= 2]);
    }
}
