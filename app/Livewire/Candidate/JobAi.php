<?php

namespace App\Livewire\Candidate;

use App\Models\Job;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiTasks;
use App\Services\Ai\Features\AiFeatures;
use App\Services\Ai\Features\AtsRules;
use App\Services\Ai\Features\SkillsGapLocal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class JobAi extends Component
{
    public Job $job;
    public string $question = '';
    public ?string $message = null;

    public function mount(Job $job): void { $this->job = $job; }

    public function run(string $feature): void
    {
        $this->message = null;
        abort_unless(in_array($feature, AiTasks::NEEDS_JOB, true), 404);
        $cv = AiTasks::defaultCv(Auth::user());
        if (! $cv) { $this->message = 'Upload a CV first.'; return; }
        try {
            $r = AiTasks::request(Auth::user(), $feature, $cv, $this->job, $feature === 'application_assist' ? $this->question : '');
            if ($r->status === 'not_configured') { $this->message = 'AI is not set up on this server yet. The free checks below still work.'; }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->message = collect($e->errors())->flatten()->first();
        }
    }

    public function render()
    {
        $user = Auth::user();
        $cv = AiTasks::defaultCv($user);
        $data = $cv?->parsed?->data;
        $results = [];
        if ($cv) {
            foreach (AiTasks::NEEDS_JOB as $f) { $results[$f] = AiTasks::existing($user, $f, $cv, $this->job, $f === 'application_assist' ? mb_substr(trim($this->question), 0, 500) : ''); }
        }
        $failed = $cv ? \App\Models\AiResult::where('user_id', $user->id)->where('job_id', $this->job->id)->whereIn('status', ['failed', 'not_configured'])->latest('id')->get()->unique('feature')->keyBy('feature') : collect();

        return view('livewire.candidate.job-ai', [
            'cv' => $cv, 'ats' => $data ? AtsRules::run($data, $this->job, $cv->extracted_text) : null, 'gap' => $data ? SkillsGapLocal::run($data, $this->job) : null,
            'results' => $results, 'failed' => $failed, 'configured' => AiManager::configured(), 'credits' => AiCredits::enabled() ? AiCredits::balance($user->id) : null,
            'pending' => collect($results)->contains(fn ($r) => $r && in_array($r->status, ['queued', 'running'], true) && ! \App\Support\Waiting::stalled($r->updated_at ?? $r->created_at)),
        ]);
    }
}
