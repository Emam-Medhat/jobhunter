<div>
    <h1>{{ __('Provider keys') }}</h1>
    <p class="muted">{{ __('Keys are stored encrypted on the server and are never shown again after saving. Enter your own account password to save or remove them. Saving a key does not enable a source.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="cred-message">{{ $message }}</p>@endif
    <label>{{ __('Your password (required to save or remove)') }}
        <input type="password" wire:model="password" autocomplete="current-password" data-testid="confirm-password"></label>
    @error('password')<p class="err" data-testid="cred-error">{{ $message }}</p>@enderror
    @foreach($fields as $source => $list)
        <section class="card" wire:key="cred-{{ $source }}" data-credential="{{ $source }}">
            <h3>{{ strtoupper($source) }}</h3>
            @foreach($list as $name => $label)
                <p><label>{{ $label }}
                    <input type="password" wire:model="values.{{ $source }}.{{ $name }}" autocomplete="off" placeholder="{{ $status[$source][$name] ? 'Configured (hidden). Type to replace.' : 'Not configured' }}" data-field="{{ $source }}-{{ $name }}"></label>
                    <small class="muted" data-testid="state-{{ $source }}-{{ $name }}">{{ $status[$source][$name] ? 'configured' : 'missing' }}</small></p>
            @endforeach
            <p class="muted">{{ __('Last updated:') }} {{ $updated[$source] ?? 'never' }}</p>
            <button type="button" wire:click="save('{{ $source }}')" data-action="save-{{ $source }}">{{ __('Save') }}</button>
            <button type="button" wire:click="remove('{{ $source }}')" data-action="remove-{{ $source }}">{{ __('Remove') }}</button>
        </section>
    @endforeach
</div>
