<?php

namespace App\Livewire\Candidate;

use App\Models\Invoice;
use App\Services\Ai\AiCredits;
use App\Services\Billing\Billing;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** The candidate's own plan page: current plan, what it includes, credit balance, own invoices. */
#[Layout('layouts.app')]
class MyPlan extends Component
{
    public function render()
    {
        $user = auth()->user();
        $plan = Billing::planFor($user);

        return view('livewire.candidate.my-plan', [
            'plan' => $plan,
            'subscription' => \App\Models\Subscription::with('plan')->where('user_id', $user->id)->where('status', 'active')->latest('id')->first(),
            'credits' => AiCredits::enabled() ? AiCredits::balance($user->id) : null,
            'invoices' => Invoice::where('user_id', $user->id)->latest('id')->limit(20)->get(),
            'features' => \App\Services\Ai\Features\AiFeatures::LABELS,
            'allPlans' => \App\Models\Plan::orderBy('id')->get(),
        ]);
    }
}
