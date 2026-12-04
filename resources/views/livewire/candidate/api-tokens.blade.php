<div>
    <h1>{{ __('API tokens') }}</h1>
    <p class="muted">{{ __('Read-only access to your own data for your scripts and tools. Endpoints: GET /api/me, GET /api/applications, GET /api/saved-searches, GET /api/jobs/{id}. Send the token as a Bearer header. The API never changes or deletes anything.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="api-message">{{ $message }}</p>@endif
    @if($plainTextToken)
        <section class="card" data-testid="new-token">
            <strong>{{ __('Your new token (shown once)') }}</strong>
            <p><code style="word-break:break-all" data-testid="plain-token">{{ $plainTextToken }}</code></p>
        </section>
    @endif
    <form wire:submit="createToken" class="filters" style="max-width:520px">
        <label>{{ __('Token name') }} <input type="text" wire:model="name" maxlength="60" data-testid="token-name" placeholder="{{ __('e.g. my script') }}"></label>
        <button type="submit" data-testid="create-token">{{ __('Create token') }}</button>
        @error('name')<span class="error">{{ $message }}</span>@enderror
    </form>
    <div data-testid="token-list">
        @forelse($tokens as $t)
            <article class="card" style="margin-bottom:10px" data-testid="token-{{ $t->id }}">
                <strong>{{ $t->name }}</strong>
                <p class="muted" style="margin:4px 0">{{ __('Created') }}: {{ \App\Support\Dates::format($t->created_at) }}@if($t->last_used_at) · {{ __('Last used') }}: {{ \App\Support\Dates::format($t->last_used_at) }}@endif</p>
                <button type="button" class="danger" wire:click="revoke({{ $t->id }})" data-testid="revoke-{{ $t->id }}">{{ __('Revoke') }}</button>
            </article>
        @empty
            <p class="muted" data-testid="no-tokens">{{ __('No active tokens.') }}</p>
        @endforelse
    </div>
</div>
