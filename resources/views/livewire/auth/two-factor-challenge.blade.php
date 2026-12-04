<div>
    <h1>{{ __('Two-factor authentication') }}</h1>
    <p class="muted">{{ $useRecovery ? __('Enter one of your recovery codes. Each works only once.') : __('Enter the 6-digit code from your authenticator app.') }}</p>
    <form wire:submit="verify">
        @if($useRecovery)
            <label>{{ __('Recovery code') }} <input type="text" wire:model="code" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="20" dir="ltr" required data-testid="recovery-input"></label>
        @else
            <label>{{ __('Code') }} <input type="text" inputmode="numeric" wire:model="code" autocomplete="one-time-code" maxlength="6" required></label>
        @endif
        @error('code')<p class="err">{{ $message }}</p>@enderror
        <button class="btn" type="submit">{{ __('Verify') }}</button>
    </form>
    <p><button class="link" type="button" wire:click="toggleRecovery" data-testid="recovery-toggle">{{ $useRecovery ? __('Use the code from my authenticator app') : __('I lost my device: use a recovery code') }}</button></p>
</div>
