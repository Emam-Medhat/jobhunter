<?php

namespace App\Services\Messaging;

use App\Models\Conversation;
use App\Models\EmployerMember;
use App\Models\Message;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase MS1: direct messages. It records what two people wrote to each other;
 * it never sends email and never contacts an employer on the user's behalf.
 */
class Messaging
{
    public const MAX_BODY = 4000;

    /** The user who speaks for a company: its owner, else its first member. Null when nobody manages it. */
    public static function employerUserFor(?int $companyId): ?User
    {
        if (! $companyId) {
            return null;
        }

        $owner = \App\Models\Company::whereKey($companyId)->value('owner_user_id');
        if ($owner) {
            return User::find($owner);
        }

        $memberId = EmployerMember::where('company_id', $companyId)->orderBy('id')->value('user_id');

        return $memberId ? User::find($memberId) : null;
    }

    public static function start(User $candidate, User $employer, ?int $companyId = null, ?int $jobId = null): Conversation
    {
        if ((int) $candidate->id === (int) $employer->id) {
            throw ValidationException::withMessages(['message' => 'You cannot message yourself.']);
        }
        if (UserBlock::between((int) $candidate->id, (int) $employer->id)) {
            throw ValidationException::withMessages(['message' => 'You cannot message this person.']);
        }

        $existing = Conversation::where('candidate_id', $candidate->id)->where('employer_id', $employer->id)
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->first();

        return $existing ?? Conversation::create([
            'candidate_id' => $candidate->id,
            'employer_id' => $employer->id,
            'company_id' => $companyId,
            'job_id' => $jobId,
        ]);
    }

    public static function send(Conversation $c, User $sender, string $body): Message
    {
        if (! $c->involves($sender)) {
            throw ValidationException::withMessages(['message' => 'You are not part of this conversation.']);
        }

        \App\Support\Throttle::hit('message', $sender->id, 30, 60, 'body');
        $other = $c->otherParty($sender);
        if ($other && UserBlock::between((int) $sender->id, (int) $other->id)) {
            // Either direction: the block stops messages from both sides, whatever the row says.
            throw ValidationException::withMessages(['body' => 'You cannot message this person.']);
        }

        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Write something first.']);
        }
        if (mb_strlen($body) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => 'Messages are limited to '.self::MAX_BODY.' characters.']);
        }

        return DB::transaction(function () use ($c, $sender, $body) {
            $m = Message::create(['conversation_id' => $c->id, 'sender_id' => $sender->id, 'body' => $body]);
            $c->forceFill(['last_message_at' => now()])->save();

            return $m;
        });
    }

    /** Marks the other party's messages in this thread as read by $user. */
    public static function markRead(Conversation $c, User $user): int
    {
        if (! $c->involves($user)) {
            return 0;
        }

        return Message::where('conversation_id', $c->id)->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')->update(['read_at' => now()]);
    }

    public static function unreadCount(User $user): int
    {
        return Message::whereNull('read_at')->where('sender_id', '!=', $user->id)
            ->whereHas('conversation', fn ($q) => $q->where('candidate_id', $user->id)->orWhere('employer_id', $user->id))
            ->count();
    }
}
