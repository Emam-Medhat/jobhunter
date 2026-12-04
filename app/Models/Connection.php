<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A mutual link: one row per pair, pending until the addressee accepts. */
class Connection extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';

    protected $fillable = ['requester_id', 'addressee_id', 'status', 'responded_at'];

    protected function casts(): array { return ['responded_at' => 'datetime']; }

    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requester_id'); }
    public function addressee(): BelongsTo { return $this->belongsTo(User::class, 'addressee_id'); }

    /** The accepted connection between two users, in either direction, or null. */
    public static function between(int $a, int $b): ?self
    {
        return static::where('status', self::ACCEPTED)
            ->where(fn ($q) => $q->where(fn ($x) => $x->where('requester_id', $a)->where('addressee_id', $b))
                ->orWhere(fn ($x) => $x->where('requester_id', $b)->where('addressee_id', $a)))
            ->first();
    }

    public static function areConnected(int $a, int $b): bool
    {
        return $a !== $b && static::between($a, $b) !== null;
    }

    /** Ids of everyone this user is connected to (accepted, either direction). */
    public static function idsFor(int $userId): array
    {
        return static::where('status', self::ACCEPTED)
            ->where(fn ($q) => $q->where('requester_id', $userId)->orWhere('addressee_id', $userId))
            ->get()
            ->map(fn ($c) => (int) $c->requester_id === $userId ? (int) $c->addressee_id : (int) $c->requester_id)
            ->all();
    }
}
