<?php

namespace App\Livewire\Messaging;

use App\Models\Conversation;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Phase MS1: the signed-in user's direct messages. Works the same for a candidate and for an employer. */
#[Layout('layouts.app')]
class Inbox extends Component
{
    #[Url(as: 'c')]
    public ?int $conversation = null;

    public string $body = '';
    public ?string $message = null;
    public array $reportReason = [];

    public function mount(): void
    {
        $mine = $this->threads();
        if ($this->conversation) {
            $c = Conversation::findOrFail($this->conversation);
            abort_unless($c->involves(Auth::user()), 404);
            Messaging::markRead($c, Auth::user());
        } elseif ($mine->isNotEmpty()) {
            $this->conversation = $mine->first()->id;
            Messaging::markRead($mine->first(), Auth::user());
        }
    }

    public function open(int $id): void
    {
        $c = Conversation::findOrFail($id);
        abort_unless($c->involves(Auth::user()), 404);
        $this->conversation = $c->id;
        Messaging::markRead($c, Auth::user());
    }

    public function send(): void
    {
        $c = Conversation::findOrFail((int) $this->conversation);
        abort_unless($c->involves(Auth::user()), 404);

        $this->validate(['body' => ['required', 'string', 'max:'.Messaging::MAX_BODY]]);
        Messaging::send($c, Auth::user(), $this->body);
        $this->reset('body');
        $this->message = __('Sent.');
    }

    /** Phase MOD1: report a message for a moderator to look at. */
    public function reportMessage(int $id): void
    {
        try {
            \App\Services\Moderation\Moderation::report(Auth::user(), 'message', $id, (string) ($this->reportReason['message-'.$id] ?? ''));
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('report.message-'.$id, $e->validator->errors()->first());

            return;
        }
        unset($this->reportReason['message-'.$id]);
        $this->message = __('Reported. A moderator will look at it.');
    }

    /** Every thread this user is part of, newest activity first. */
    private function threads()
    {
        $me = (int) Auth::id();

        return Conversation::where(fn ($q) => $q->where('candidate_id', $me)->orWhere('employer_id', $me))
            ->with(['candidate.candidateProfile', 'employer.candidateProfile', 'company:id,name', 'job:id,title'])
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->get();
    }

    public function render()
    {
        $threads = $this->threads();
        $open = $this->conversation ? $threads->firstWhere('id', $this->conversation) : null;

        return view('livewire.messaging.inbox', [
            'threads' => $threads,
            'open' => $open,
            'messages' => $open ? $open->messages()->whereNull('hidden_at')->with('sender.candidateProfile')->get() : collect(),
            'unread' => Messaging::unreadCount(Auth::user()),
        ]);
    }
}
