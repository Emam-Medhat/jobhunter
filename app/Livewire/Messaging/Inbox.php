<?php

namespace App\Livewire\Messaging;

use App\Models\Conversation;
use App\Models\UserBlock;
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

    /** Phase BLK1: block the other person in the open thread. Stored one way, felt both ways. */
    public function blockCounterparty(): void
    {
        $c = Conversation::findOrFail((int) $this->conversation);
        abort_unless($c->involves(Auth::user()), 404);
        $other = $c->otherParty(Auth::user());
        abort_unless($other, 404);

        UserBlock::firstOrCreate(['blocker_id' => Auth::id(), 'blocked_id' => $other->id]);
        \App\Services\AuditLogger::log('user.blocked', $other);
        $this->message = __('Blocked. Neither of you can message the other now.');
    }

    public function unblockCounterparty(): void
    {
        $c = Conversation::findOrFail((int) $this->conversation);
        abort_unless($c->involves(Auth::user()), 404);
        $other = $c->otherParty(Auth::user());
        abort_unless($other, 404);

        UserBlock::where('blocker_id', Auth::id())->where('blocked_id', $other->id)->delete();
        \App\Services\AuditLogger::log('user.unblocked', $other);
        $this->message = __('Unblocked. You can message each other again.');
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
            ->limit(100)
            ->get();
    }

    public function render()
    {
        $threads = $this->threads();
        $open = $this->conversation ? $threads->firstWhere('id', $this->conversation) : null;

        $me = (int) Auth::id();
        $other = $open?->otherParty(Auth::user());

        return view('livewire.messaging.inbox', [
            'threads' => $threads,
            'open' => $open,
            'blocked' => $other ? UserBlock::between($me, (int) $other->id) : false,
            'iBlocked' => $other ? in_array((int) $other->id, UserBlock::blockedIds($me), true) : false,
            'messages' => $open ? $open->messages()->whereNull('hidden_at')->with('sender.candidateProfile')->reorder()->latest('id')->limit(200)->get()->reverse()->values() : collect(),
            'unread' => Messaging::unreadCount(Auth::user()),
        ]);
    }
}
