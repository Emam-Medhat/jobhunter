<?php

namespace App\Livewire\Candidate;

use App\Models\Cv;
use App\Models\CvOptimization;
use App\Models\Job;
use App\Services\AuditLogger;
use App\Services\Cv\Optimizer;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CvOptimize extends Component
{
    public int $cvId;
    #[\Livewire\Attributes\Url(as: 'job')] public ?int $jobId = null;
    public array $accept = [];      // change ids the user ticked
    public array $keywords = [];    // suggested keywords the user confirms they have
    public ?int $resultId = null;

    public function mount(int $cv): void
    {
        $this->cvId = $cv;
        $this->cv();
        if ($this->jobId) { Job::where('status', 'active')->findOrFail($this->jobId); }
    }

    private function cv(): Cv
    {
        return Cv::where('user_id', Auth::id())->with('parsed')->findOrFail($this->cvId);
    }

    private function mine(int $id): CvOptimization
    {
        return CvOptimization::where('user_id', Auth::id())->where('cv_id', $this->cvId)->findOrFail($id);
    }

    public function start(): void
    {
        Optimizer::request($this->cv(), $this->jobId ? Job::find($this->jobId) : null);
    }

    public function approve(int $id): void
    {
        $o = $this->mine($id);
        $new = Optimizer::approve($o, array_map('intval', $this->accept), array_map('strval', $this->keywords));
        AuditLogger::log('cv.optimized_approved', Auth::user(), ['cv_id' => $this->cvId, 'new_cv_id' => $new->id]);
        $this->resultId = $new->id;
        $this->accept = []; $this->keywords = [];
    }

    public function reject(int $id): void
    {
        $o = $this->mine($id);
        abort_unless($o->status === 'ready', 409);
        $o->forceFill(['status' => 'rejected'])->save();
    }

    public function render()
    {
        return view('livewire.candidate.cv-optimize', [
            'cv' => $this->cv(), 'job' => $this->jobId ? Job::find($this->jobId) : null,
            'items' => CvOptimization::where('cv_id', $this->cvId)->where('user_id', Auth::id())->orderByDesc('id')->limit(10)->get(),
        ]);
    }
}
