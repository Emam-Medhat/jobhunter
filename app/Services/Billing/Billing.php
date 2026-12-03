<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Plans and internal subscriptions/invoices. No payment provider is involved anywhere in this class:
 * assigning a plan and marking an invoice paid are manual admin actions until real payments are approved.
 */
class Billing
{
    /** Every user without an active subscription is on the free plan. */
    public static function planFor(User $user): Plan
    {
        $sub = Subscription::with('plan')->where('user_id', $user->id)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('id')->first();
        if ($sub) { return $sub->plan; }

        // No active subscription: the free plan. If plans were never seeded, nothing is restricted (an in-memory default), never an error.
        return Plan::where('code', 'free')->first() ?? new Plan(['code' => 'free', 'name' => 'Free', 'monthly_ai_credits' => 0, 'max_cvs' => PHP_INT_MAX, 'features' => null]);
    }

    public static function allows(User $user, string $feature): bool
    {
        return self::planFor($user)->allows($feature);
    }

    public static function maxCvs(User $user): int
    {
        return self::planFor($user)->max_cvs;
    }

    /** Assign a plan by hand (internal). Cancels any current active subscription. Grants the plan's monthly AI credits once, at start. */
    public static function assign(User $user, Plan $plan, ?int $actorId, int $days = 30): Subscription
    {
        return DB::transaction(function () use ($user, $plan, $actorId, $days) {
            Subscription::where('user_id', $user->id)->where('status', 'active')
                ->update(['status' => 'canceled', 'canceled_at' => now(), 'updated_at' => now()]);
            $sub = Subscription::create([
                'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'source' => 'internal',
                'starts_at' => now(), 'ends_at' => now()->addDays($days),
            ]);
            if ($plan->monthly_ai_credits > 0) {
                \App\Services\Ai\AiCredits::grant($user->id, $plan->monthly_ai_credits, "Plan {$plan->code} period start", $actorId);
            }

            return $sub;
        });
    }

    /** Issue an internal invoice for a subscription. Amount is null while the plan has no price. */
    public static function issueInvoice(Subscription $sub, ?string $note = null): Invoice
    {
        $plan = $sub->plan;
        $seq = (int) (Invoice::max('id') ?? 0) + 1;

        return Invoice::create([
            'number' => sprintf('INV-%s-%04d', now()->format('Y'), $seq),
            'user_id' => $sub->user_id, 'subscription_id' => $sub->id,
            'amount_cents' => $plan->price_cents, 'currency' => $plan->currency,
            'status' => 'open', 'note' => $note, 'issued_at' => now(), 'due_at' => now()->addDays(14),
        ]);
    }

    public static function markPaid(Invoice $inv): void
    {
        $inv->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
    }

    public static function void(Invoice $inv): void
    {
        $inv->forceFill(['status' => 'void'])->save();
    }
}
