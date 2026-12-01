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
    public array $weights = [];
    public ?string $message = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $this->provider = (string) Settings::get('ai.provider', '');
        foreach (AiManager::DEFAULT_MODELS as $p => $m) { $this->models[$p] = AiManager::model($p); }
        $this->weights = \App\Services\Matching\Weights::get();
        $this->dailyLimit = (int) Settings::get('ai.daily_limit_per_user', 5);
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $this->validate(['provider' => 'nullable|in:openai,anthropic,gemini', 'models.*' => 'required|string|max:80|regex:/^[A-Za-z0-9._\-:]+$/', 'dailyLimit' => 'required|integer|between:0,100', 'weights.*' => 'required|numeric|between:0,100']);
        if (array_sum(array_map('floatval', $this->weights)) <= 0) { $this->addError('weights', 'At least one weight must be above zero.'); return; }
        Settings::set('ai.provider', $this->provider ?: null, auth()->id());
        foreach ($this->models as $p => $m) { if (isset(AiManager::DEFAULT_MODELS[$p])) { Settings::set("ai.model.$p", $m, auth()->id()); } }
        Settings::set('ai.daily_limit_per_user', $this->dailyLimit, auth()->id());
        Settings::set('match.weights', array_intersect_key(array_map('floatval', $this->weights), \App\Services\Matching\Weights::DEFAULTS), auth()->id());
        AuditLogger::log('settings.ai_updated', null, ['provider' => $this->provider ?: 'none']);
        $this->message = 'Saved.';
    }

    public function render()
    {
        $keys = [];
        foreach (AiManager::PROVIDERS as $p => $src) { $keys[$p] = SourceCredentials::has($src, 'key'); }

        return view('livewire.admin.system-settings', ['keys' => $keys]);
    }
}
