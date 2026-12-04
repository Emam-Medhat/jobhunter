<div>
    <h1>{{ __('Two-factor authentication') }}</h1>
    <p class="muted">{{ __('Enter the 6-digit code from your authenticator app.') }}</p>
    <form wire:submit="verify">
        <label>{{ __('Code') }} <input type="text" inputmode="numeric" wire:model="code" autocomplete="one-time-code" maxlength="6" required></label>
        @error('code')<p class="err">{{ $message }}</p>@enderror
        <button class="btn" type="submit">{{ __('Verify') }}</button>
    </form>
</div>
