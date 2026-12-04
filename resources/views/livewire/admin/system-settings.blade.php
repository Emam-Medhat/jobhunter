<div>
    <h1>{{ __('System settings') }}</h1>
    @if($message)<p class="ok" data-testid="settings-message">{{ $message }}</p>@endif
    <form wire:submit="save" class="stack">
        <fieldset><legend>{{ __('AI provider (server-side only)') }}</legend>
            <p class="muted">{{ __('API keys are entered on the') }} <a href="{{ route('admin.credentials') }}">{{ __('Credentials') }}</a> {{ __('page. They are never shown here. A provider works only after a key is saved and a real request has succeeded.') }}</p>
            <label>{{ __('Active provider') }}
                <select wire:model="provider" aria-label="{{ __('AI provider') }}"><option value="">{{ __('None (AI analysis disabled)') }}</option>
                    @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                </select></label>
            @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)
                <label>{{ $n }} {{ __('model') }} <input type="text" wire:model="models.{{ $k }}" aria-label="{{ $n }} model"> <span class="muted">{{ __('key:') }} {{ $keys[$k] ? 'saved' : 'not set' }}</span></label>
            @endforeach
            <p class="muted">{{ __('Fallback order: if the active provider fails, the next one ticked here is tried. A provider is used only if its key is saved.') }}</p>
            @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)
                <label class="inline"><input type="checkbox" value="{{ $k }}" wire:model="fallback" aria-label="Fallback {{ $n }}"> {{ $n }} {{ __('as fallback') }}</label>
            @endforeach
            <p class="muted">{{ __('Price per million tokens in USD, from the provider\'s own price page. Leave empty if unknown: costs then show as "not priced". No prices are built in.') }}</p>
            @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)
                <label>{{ $n }} {{ __('input') }} <input type="number" step="any" min="0" wire:model="prices.{{ $k }}.in" aria-label="{{ $n }} input price"></label>
                <label>{{ $n }} {{ __('output') }} <input type="number" step="any" min="0" wire:model="prices.{{ $k }}.out" aria-label="{{ $n }} output price"></label>
            @endforeach
            <label class="inline"><input type="checkbox" wire:model="creditsOn" aria-label="{{ __('Use AI credits') }}"> {{ __('Use internal AI credits (off: nothing is charged or limited by credits)') }}</label>
            <p class="muted">{{ __('Credits are an internal balance, not money. A request is charged only after a valid answer is saved: failed requests cost nothing.') }}</p>
            @foreach(\App\Services\Ai\AiCredits::FEATURES as $f => $d)
                <label>{{ __(\App\Services\Ai\Features\AiFeatures::LABELS[$f]) }} {{ __('costs') }} <input type="number" min="0" max="1000" wire:model="creditCosts.{{ $f }}" aria-label="Credits {{ $f }}"> {{ __('credits') }}</label>
            @endforeach
            <label>{{ __('AI analyses per user per day') }} <input type="number" min="0" max="100" wire:model="dailyLimit" aria-label="{{ __('Daily limit') }}"></label>
            @error('models.*')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <fieldset><legend>{{ __('Job match weights') }}</legend>
            <p class="muted">{{ __('Relative importance of each criterion (0 to 100). Criteria without data for a job are skipped. Each user\'s matches are recalculated in the background the next time they open Recommended jobs.') }}</p>
            @foreach(\App\Services\Matching\Weights::LABELS as $k => $label)
                <label>{{ __($label) }} <input type="number" min="0" max="100" step="1" wire:model="weights.{{ $k }}" aria-label="{{ __('Weight') }} {{ __($label) }}"></label>
            @endforeach
            @error('weights')<p class="error">{{ $message }}</p>@enderror @error('weights.*')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <button type="submit">{{ __('Save settings') }}</button>
    </form>
    <section class="card"><h2>{{ __('Check a provider with a real request') }}</h2>
        <p class="muted">{{ __('Sends one tiny fixed prompt (no user data) and uses a few tokens. A provider counts as working only after this succeeds.') }}</p>
        @foreach(['openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Gemini'] as $k => $n)
            <button type="button" wire:click="check('{{ $k }}')" @disabled(! $keys[$k]) data-testid="check-{{ $k }}">{{ __('Check') }} {{ $n }}</button>
        @endforeach
        @if($checkResult)<p role="status" data-testid="check-result">{{ $checkResult }}</p>@endif
        <p><a href="{{ route('admin.ai-usage') }}">{{ __('AI usage and cost') }}</a></p>
    </section>
</div>
