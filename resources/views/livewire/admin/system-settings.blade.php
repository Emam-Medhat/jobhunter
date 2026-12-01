<div>
    <h1>System settings</h1>
    @if($message)<p class="ok" data-testid="settings-message">{{ $message }}</p>@endif
    <form wire:submit="save" class="stack">
        <fieldset><legend>AI provider (server-side only)</legend>
            <p class="muted">API keys are entered on the <a href="{{ route('admin.credentials') }}">Credentials</a> page. They are never shown here. A provider works only after a key is saved and a real request has succeeded.</p>
            <label>Active provider
                <select wire:model="provider" aria-label="AI provider"><option value="">None (AI analysis disabled)</option>
                    @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                </select></label>
            @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)
                <label>{{ $n }} model <input type="text" wire:model="models.{{ $k }}" aria-label="{{ $n }} model"> <span class="muted">key: {{ $keys[$k] ? 'saved' : 'not set' }}</span></label>
            @endforeach
            <label>AI analyses per user per day <input type="number" min="0" max="100" wire:model="dailyLimit" aria-label="Daily limit"></label>
            @error('models.*')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <button type="submit">Save settings</button>
    </form>
</div>
