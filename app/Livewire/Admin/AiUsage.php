<?php

namespace App\Livewire\Admin;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AiUsage extends Component
{
    public function render()
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $since = now()->subDays(30);
        $rows = DB::table('ai_usage_logs')->where('created_at', '>=', $since)->groupBy('provider', 'model')->orderBy('provider')
            ->selectRaw("provider, model, COUNT(*) calls, SUM(outcome='ok') ok, SUM(outcome='failed') failed, SUM(fallback) fallback_calls, COALESCE(SUM(tokens_in),0) tin, COALESCE(SUM(tokens_out),0) tout, AVG(latency_ms) latency, SUM(est_cost_usd) cost, SUM(est_cost_usd IS NULL) unpriced")->get();
        $errors = DB::table('ai_usage_logs')->where('created_at', '>=', $since)->where('outcome', 'failed')->groupBy('provider', 'error_kind')->selectRaw('provider, error_kind, COUNT(*) n')->get();
        $recent = DB::table('ai_usage_logs')->orderByDesc('id')->limit(20)->get();

        return view('livewire.admin.ai-usage', ['rows' => $rows, 'errors' => $errors, 'recent' => $recent]);
    }
}
