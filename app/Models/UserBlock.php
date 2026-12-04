<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase BLK1: one person blocking another. The row records who blocked whom, but the effect is mutual:
 * neither of the two can message the other or see the other's posts.
 */
class UserBlock extends Model
{
    protected $guarded = [];

    public function blocker(): BelongsTo { return $this->belongsTo(User::class, 'blocker_id'); }
    public function blocked(): BelongsTo { return $this->belongsTo(User::class, 'blocked_id'); }

    /** True when either one has blocked the other. A user never blocks themselves. */
    public static function between(int $a, int $b): bool
    {
        if ($a === $b) {
            return false;
        }

        return static::query()
            ->where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))
            ->exists();
    }

    /** Everyone this user must not see or be seen by: the people they blocked and the people who blocked them. */
    public static function relatedIds(int $userId): array
    {
        return static::query()->where('blocker_id', $userId)->pluck('blocked_id')
            ->merge(static::query()->where('blocked_id', $userId)->pluck('blocker_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function blockedIds(int $userId): array
    {
        return static::query()->where('blocker_id', $userId)->pluck('blocked_id')->map(fn ($id) => (int) $id)->all();
    }
}
