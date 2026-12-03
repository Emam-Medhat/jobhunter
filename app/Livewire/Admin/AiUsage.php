<?php

namespace App\Livewire\Admin;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AiUsage extends Component
{
    public string $grantEmail = '';
    public int $grantAmount = 0;
    public ?string $message = null;

    public function grant(): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $this->validate(['grantEmail' => 'required|email', 'grantAmount' => 'required|integer|between:-100000,100000|not_in:0']);
        $u = \App\Models\User::where('email', $this->grantEmail)->first();
        if (! $u) { $this->addError('grantEmail', 'No user with this email.'); return; }
        $bal = \App\Services\Ai\AiCredits::balance($u->id) + $this->grantAmount;
        if ($bal < 0) { $this->addError('grantAmount', 'The balance cannot go below 0.'); return; }
        $new = \App\Services\Ai\AiCredits::grant($u->id, $this->grantAmount, 'Admin adjustment', auth()->id());
        \App\Services\AuditLogger::log('ai.credits_adjusted', null, ['user_id' => $u->id, 'delta' => $this->grantAmount]);
        $this->message = "Balance for {$u->email} is now $new.";
        $this->grantAmount = 0;
    }

    public function render()
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $since = now()->subDays(30);
        $rows = DB::table('ai_usage_logs')->where('created_at', '>=', $since)->groupBy('provider', 'model')->orderBy('provider')
            ->selectRaw("provider, model, COUNT(*) calls, SUM(outcome='ok') ok, SUM(outcome='failed') failed, SUM(fallback) fallback_calls, COALESCE(SUM(tokens_in),0) tin, COALESCE(SUM(tokens_out),0) tout, AVG(latency_ms) latency, SUM(est_cost_usd) cost, SUM(est_cost_usd IS NULL) unpriced")->get();
        $errors = DB::table('ai_usage_logs')->where('created_at', '>=', $since)->where('outcome', 'failed')->groupBy('provider', 'error_kind')->selectRaw('provider, error_kind, COUNT(*) n')->get();
        $recent = DB::table('ai_usage_logs')->orderByDesc('id')->limit(20)->get();

        $credits = DB::table('ai_credit_ledger')->join('users', 'users.id', '=', 'ai_credit_ledger.user_id')->orderByDesc('ai_credit_ledger.id')->limit(15)->get(['users.email', 'delta', 'balance_after', 'reason', 'ai_credit_ledger.created_at']);
        $results = DB::table('ai_results')->where('created_at', '>=', $since)->groupBy('feature')->selectRaw("feature, COUNT(*) n, SUM(status='ok') ok, SUM(status='failed') failed, SUM(credits_charged) credits")->get();

        // Provider health: the most recent call per provider with its outcome (Phase G).
        $lastByProvider = DB::table('ai_usage_logs')->selectRaw('provider, MAX(id) last_id')->groupBy('provider')->pluck('last_id', 'provider');
        $providerHealth = DB::table('ai_usage_logs')->whereIn('id', $lastByProvider->values())->get()->keyBy('provider');

        return view('livewire.admin.ai-usage', ['credits' => $credits, 'results' => $results, 'rows' => $rows, 'failures' => $errors, 'recent' => $recent, 'providerHealth' => $providerHealth]);
    }
}
