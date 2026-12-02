<?php

namespace App\Livewire\Admin;

use App\Services\Ai\AiManager;
use App\Services\AuditLogger;
use App\Services\Settings;
use App\Services\Sources\SourceCredentials;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class SystemSettings extends Component
{
    public string $provider = '';
    public array $models = [];
    public int $dailyLimit = 5;
    public array $fallback = [];
    public bool $creditsOn = false;
    public array $creditCosts = [];
    public array $prices = [];
    public ?string $checkResult = null;
    public array $weights = [];
    public ?string $message = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $this->provider = (string) Settings::get('ai.provider', '');
        foreach (AiManager::DEFAULT_MODELS as $p => $m) { $this->models[$p] = AiManager::model($p); }
        $this->weights = \App\Services\Matching\Weights::get();
        $this->dailyLimit = (int) Settings::get('ai.daily_limit_per_user', 5);
        $this->fallback = (array) Settings::get('ai.fallback', []);
        $this->creditsOn = \App\Services\Ai\AiCredits::enabled();
        foreach (array_keys(\App\Services\Ai\AiCredits::FEATURES) as $f) { $this->creditCosts[$f] = \App\Services\Ai\AiCredits::cost($f); }
        foreach (array_keys(AiManager::PROVIDERS) as $p) { $pr = AiManager::price($p); $this->prices[$p] = ['in' => $pr['in'] ?? '', 'out' => $pr['out'] ?? '']; }
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $this->validate(['provider' => 'nullable|in:openai,anthropic,gemini', 'models.*' => 'required|string|max:80|regex:/^[A-Za-z0-9._\-:]+$/', 'dailyLimit' => 'required|integer|between:0,100', 'fallback.*' => 'in:openai,anthropic,gemini', 'creditCosts.*' => 'required|integer|between:0,1000', 'prices.*.in' => 'nullable|numeric|min:0|max:100000', 'prices.*.out' => 'nullable|numeric|min:0|max:100000', 'weights.*' => 'required|numeric|between:0,100']);
        if (array_sum(array_map('floatval', $this->weights)) <= 0) { $this->addError('weights', 'At least one weight must be above zero.'); return; }
        Settings::set('ai.provider', $this->provider ?: null, auth()->id());
        foreach ($this->models as $p => $m) { if (isset(AiManager::DEFAULT_MODELS[$p])) { Settings::set("ai.model.$p", $m, auth()->id()); } }
        Settings::set('ai.credits_enabled', $this->creditsOn, auth()->id());
        foreach ($this->creditCosts as $f => $c) { if (isset(\App\Services\Ai\AiCredits::FEATURES[$f])) { Settings::set("ai.credit_cost.$f", (int) $c, auth()->id()); } }
        Settings::set('ai.fallback', array_values(array_unique(array_filter($this->fallback))), auth()->id());
        foreach ($this->prices as $p => $pr) {
            if (! isset(AiManager::PROVIDERS[$p])) { continue; }
            Settings::set("ai.price.$p", ($pr['in'] === '' || $pr['out'] === '' || $pr['in'] === null || $pr['out'] === null) ? null : ['in' => (float) $pr['in'], 'out' => (float) $pr['out']], auth()->id());
        }
        Settings::set('ai.daily_limit_per_user', $this->dailyLimit, auth()->id());
        Settings::set('match.weights', array_intersect_key(array_map('floatval', $this->weights), \App\Services\Matching\Weights::DEFAULTS), auth()->id());
        AuditLogger::log('settings.ai_updated', null, ['provider' => $this->provider ?: 'none']);
        $this->message = 'Saved.';
    }

    /** One real request to one provider. Costs a few tokens; only an admin can trigger it and it sends no user data. */
    public function check(string $provider): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        abort_unless(isset(AiManager::PROVIDERS[$provider]), 404);
        try {
            $r = AiManager::check($provider, auth()->id());
            $ok = ($r['json']['ok'] ?? null) === true;
            $this->checkResult = $provider.': '.($ok ? 'real request succeeded' : 'the provider answered, but not as expected').' ('.($r['tokens_in'] ?? '?').' tokens in, '.($r['tokens_out'] ?? '?').' out)';
        } catch (\App\Services\Ai\AiException $e) {
            $this->checkResult = $provider.': FAILED ('.$e->kind.'): '.$e->getMessage();
        }
    }

    public function render()
    {
        $keys = [];
        foreach (AiManager::PROVIDERS as $p => $src) { $keys[$p] = SourceCredentials::has($src, 'key'); }

        return view('livewire.admin.system-settings', ['keys' => $keys]);
    }
}
