<?php

namespace App\Services\Ai;

use App\Models\AiResult;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Internal AI credits. Off by default: when off, nothing is charged and nobody is blocked.
 * A charge happens only when a result is saved as "ok", inside the same transaction, once per result (unique ledger row).
 * A failed, retried, not-configured or invalid-answer request never charges. No money and no payment provider is involved.
 */
class AiCredits
{
    public const FEATURES = ['ats_ai' => 1, 'skills_gap' => 1, 'interview_prep' => 2, 'application_assist' => 2, 'rerank' => 1];

    public static function enabled(): bool { return (bool) Settings::get('ai.credits_enabled', false); }

    public static function cost(string $feature): int { return max(0, (int) Settings::get("ai.credit_cost.$feature", self::FEATURES[$feature] ?? 1)); }

    public static function balance(int $userId): int { return (int) (DB::table('ai_credit_ledger')->where('user_id', $userId)->orderByDesc('id')->value('balance_after') ?? 0); }

    public static function grant(int $userId, int $amount, string $reason, ?int $actorId): int
    {
        return DB::transaction(function () use ($userId, $amount, $reason, $actorId) {
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $bal = self::balance($userId) + $amount;
            DB::table('ai_credit_ledger')->insert(['user_id' => $userId, 'delta' => $amount, 'balance_after' => $bal, 'reason' => mb_substr($reason, 0, 120), 'actor_id' => $actorId, 'created_at' => now()]);

            return $bal;
        });
    }

    public static function canAfford(int $userId, string $feature): bool { return ! self::enabled() || self::balance($userId) >= self::cost($feature); }

    /** Marks the result ok and charges, atomically. Returns credits charged. */
    public static function completeAndCharge(AiResult $r, array $attributes): int
    {
        return DB::transaction(function () use ($r, $attributes) {
            User::whereKey($r->user_id)->lockForUpdate()->firstOrFail();
            $cost = self::enabled() ? self::cost($r->feature) : 0;
            $charged = 0;
            if ($cost > 0 && ! DB::table('ai_credit_ledger')->where('ai_result_id', $r->id)->exists()) {
                $bal = self::balance($r->user_id);
                if ($bal >= $cost) {
                    DB::table('ai_credit_ledger')->insert(['user_id' => $r->user_id, 'delta' => -$cost, 'balance_after' => $bal - $cost, 'reason' => 'AI: '.$r->feature, 'ai_result_id' => $r->id, 'created_at' => now()]);
                    $charged = $cost;
                }
            }
            $r->forceFill($attributes + ['status' => 'ok', 'credits_charged' => $charged, 'error' => null, 'completed_at' => now()])->save();

            return $charged;
        });
    }
}
