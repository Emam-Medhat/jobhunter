<?php

namespace App\Livewire\Candidate;

use App\Models\Application;
use App\Services\Applications\ApplicationTracker;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Applications extends Component
{
    public string $title = '';
    public string $company_name = '';
    public string $url = '';
    public string $stage = 'wishlist';
    public ?int $cvId = null;
    public string $interview_at = '';
    public string $interview_kind = 'video';
    public string $interview_where = '';
    public string $interview_interviewer = '';
    public string $interview_notes = '';
    public bool $showArchived = false;
    public ?int $openId = null;
    public string $notes = '';
    public string $next_action = '';
    public string $next_action_at = '';
    public ?string $message = null;

    private function mine(int $id): Application { return Application::where('user_id', Auth::id())->findOrFail($id); }

    public function add(): void
    {
        $a = ApplicationTracker::manual(Auth::user(), ['title' => $this->title, 'company_name' => $this->company_name, 'url' => $this->url, 'stage' => $this->stage]);
        $this->reset('title', 'company_name', 'url');
        $this->message = 'Added "'.$a->title.'".';
    }

    public function move(int $id, string $stage): void { ApplicationTracker::move($this->mine($id), $stage); }

    public function open(int $id): void
    {
        $a = $this->mine($id);
        $this->openId = $a->id; $this->notes = (string) $a->notes; $this->next_action = (string) $a->next_action; $this->next_action_at = (string) $a->next_action_at?->toDateString();
        $this->cvId = $a->cv_id;
    }

    /** Phase P1: record an interview the user has scheduled. */
    public function addInterview(): void
    {
        $a = $this->mine((int) $this->openId);
        try {
            ApplicationTracker::addInterview($a, [
                'scheduled_at' => $this->interview_at, 'kind' => $this->interview_kind,
                'where' => $this->interview_where, 'interviewer' => $this->interview_interviewer,
                'notes' => $this->interview_notes,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('interview', $e->validator->errors()->first());

            return;
        }
        $this->reset('interview_at', 'interview_where', 'interview_interviewer', 'interview_notes');
        $this->message = __('Interview recorded.');
    }

    public function deleteInterview(int $id): void
    {
        $a = $this->mine((int) $this->openId);
        $i = \App\Models\ApplicationInterview::where('application_id', $a->id)->findOrFail($id);
        $i->delete();
        $this->message = __('Interview removed.');
    }

    public function saveDetails(): void
    {
        ApplicationTracker::update($this->mine((int) $this->openId), ['notes' => $this->notes, 'next_action' => $this->next_action, 'next_action_at' => $this->next_action_at, 'cv_id' => $this->cvId]);
        $this->message = 'Saved.';
    }

    public function archive(int $id, bool $on = true): void { ApplicationTracker::archive($this->mine($id), $on); if ($this->openId === $id) { $this->openId = null; } }

    /** Phase M: fill the editor with the stage-based suggestion; the user still saves explicitly. */
    public function suggestFollowUp(): void
    {
        $a = $this->mine((int) $this->openId);
        $s = ApplicationTracker::suggest($a->stage);
        $this->message = $s ? null : __('No suggested follow-up for this stage.');
        if ($s) { $this->next_action = $s['next_action']; $this->next_action_at = $s['next_action_at']; }
    }

    /** Phase M: push the next step a week out. */
    public function snooze(int $id): void
    {
        ApplicationTracker::snooze($this->mine($id));
        $this->message = __('Snoozed for a week.');
        if ($this->openId === $id) { $this->open($id); }
    }

    public function render()
    {
        $q = Application::where('user_id', Auth::id())->with('job:id,status');
        $q = $this->showArchived ? $q->whereNotNull('archived_at') : $q->whereNull('archived_at');
        $all = $q->orderByRaw('next_action_at IS NULL, next_action_at')->orderByDesc('id')->limit(500)->get();
        $open = $this->openId ? Application::where('user_id', Auth::id())->with(['events', 'interviews'])->find($this->openId) : null;

        return view('livewire.candidate.applications', ['columns' => $all->groupBy('stage'), 'open' => $open,
            'cvs' => \App\Models\Cv::where('user_id', Auth::id())->orderByDesc('version')->get(['id', 'label', 'version']), 'due' => $all->filter(fn ($a) => $a->next_action_at && $a->next_action_at->lte(today()) && ! in_array($a->stage, ['hired', 'rejected', 'withdrawn'], true))->count()]);
    }
}
