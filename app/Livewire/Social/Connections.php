<?php

namespace App\Livewire\Social;

use App\Models\Connection;
use App\Models\Follow;
use App\Notifications\ConnectionActivity;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Connections (mutual, must be accepted) and followers (one-way, no acceptance). */
#[Layout('layouts.app')]
class Connections extends Component
{
    public string $q = '';
    public ?string $message = null;

    public function sendRequest(int $userId): void
    {
        $me = (int) Auth::id();
        abort_if($userId === $me, 422, 'You cannot connect to yourself.');
        abort_unless(User::whereKey($userId)->exists(), 404);

        $existing = Connection::where(fn ($q) => $q->where('requester_id', $me)->where('addressee_id', $userId))
            ->orWhere(fn ($q) => $q->where('requester_id', $userId)->where('addressee_id', $me))
            ->first();

        if ($existing) {
            $this->message = $existing->status === Connection::ACCEPTED
                ? __('You are already connected.')
                : __('A request is already pending between you.');

            return;
        }

        Connection::create(['requester_id' => $me, 'addressee_id' => $userId, 'status' => Connection::PENDING]);
        User::find($userId)?->notify(new ConnectionActivity(Auth::user()->displayName(), 'request'));
        $this->message = __('Request sent.');
    }

    public function accept(int $connectionId): void
    {
        $c = Connection::findOrFail($connectionId);
        abort_unless((int) $c->addressee_id === (int) Auth::id(), 403);
        $c->update(['status' => Connection::ACCEPTED, 'responded_at' => now()]);
        User::find($c->requester_id)?->notify(new ConnectionActivity(Auth::user()->displayName(), 'accepted'));
        $this->message = __('Connection accepted.');
    }

    public function decline(int $connectionId): void
    {
        $c = Connection::findOrFail($connectionId);
        abort_unless((int) $c->addressee_id === (int) Auth::id(), 403);
        $c->update(['status' => Connection::DECLINED, 'responded_at' => now()]);
        $this->message = __('Request declined.');
    }

    /** Withdraw your own outgoing request, or remove an existing connection. */
    public function remove(int $connectionId): void
    {
        $c = Connection::findOrFail($connectionId);
        abort_unless(in_array((int) Auth::id(), [(int) $c->requester_id, (int) $c->addressee_id], true), 403);
        $c->delete();
        $this->message = __('Removed.');
    }

    public function toggleFollow(int $userId): void
    {
        $me = (int) Auth::id();
        abort_if($userId === $me, 422, 'You cannot follow yourself.');

        $f = Follow::where('follower_id', $me)->where('following_id', $userId)->first();
        if ($f) {
            $f->delete();
        } else {
            Follow::create(['follower_id' => $me, 'following_id' => $userId]);
        }
    }

    public function render()
    {
        $me = (int) Auth::id();
        $connectionIds = Connection::idsFor($me);

        $search = null;
        if (mb_strlen(trim($this->q)) >= 2) {
            $search = User::query()
                ->whereKeyNot($me)
                ->where(fn ($q) => $q->where('name', 'like', '%'.trim($this->q).'%')
                    ->orWhereHas('candidateProfile', fn ($p) => $p->where('full_name', 'like', '%'.trim($this->q).'%')))
                ->with('candidateProfile')->limit(12)->get();
        }

        return view('livewire.social.connections', [
            'incoming' => Connection::with('requester.candidateProfile')->where('addressee_id', $me)->where('status', Connection::PENDING)->latest()->limit(100)->get(),
            'outgoing' => Connection::with('addressee.candidateProfile')->where('requester_id', $me)->where('status', Connection::PENDING)->latest()->get(),
            'connections' => User::whereIn('id', $connectionIds)->with('candidateProfile')->orderBy('name')->limit(200)->get(),
            'following' => User::whereIn('id', Follow::where('follower_id', $me)->pluck('following_id'))->with('candidateProfile')->orderBy('name')->limit(200)->get(),
            'followers' => User::whereIn('id', Follow::where('following_id', $me)->pluck('follower_id'))->with('candidateProfile')->orderBy('name')->limit(200)->get(),
            'search' => $search,
        ]);
    }
}
