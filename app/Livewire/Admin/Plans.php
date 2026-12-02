<?php

namespace App\Livewire\Admin;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\Billing;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Plans and internal subscriptions. Assigning a plan is a manual admin action; no payment provider exists. */
#[Layout('layouts.app')]
class Plans extends Component
{
    public string $assignEmail = '';
    public string $assignPlan = 'pro';
    public ?string $message = null;

    public function assign(): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $this->validate(['assignEmail' => 'required|email', 'assignPlan' => 'required|exists:plans,code']);
        $u = User::where('email', $this->assignEmail)->first();
        if (! $u) { $this->addError('assignEmail', 'No user with this email.'); return; }
        $sub = Billing::assign($u, Plan::where('code', $this->assignPlan)->firstOrFail(), auth()->id());
        AuditLogger::log('billing.plan_assigned', null, ['user_id' => $u->id, 'plan' => $this->assignPlan, 'subscription_id' => $sub->id]);
        $this->message = "{$u->email} is now on {$this->assignPlan} until {$sub->ends_at->toDateString()}.";
    }

    public function cancel(int $id): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $sub = Subscription::where('status', 'active')->findOrFail($id);
        $sub->forceFill(['status' => 'canceled', 'canceled_at' => now()])->save();
        AuditLogger::log('billing.subscription_canceled', null, ['subscription_id' => $id, 'user_id' => $sub->user_id]);
        $this->message = "Subscription #{$id} canceled.";
    }

    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        return view('livewire.admin.plans', [
            'plans' => Plan::orderBy('id')->get(),
            'subs' => Subscription::with('user:id,email', 'plan')->latest('id')->limit(50)->get(),
        ]);
    }
}
