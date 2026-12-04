<div>
    <h1>{{ __('Security') }}</h1>
    @if($message)<p class="ok">{{ $message }}</p>@endif
    <section class="card"><h2>{{ __('Change password') }}</h2>
        <form wire:submit="changePassword">
            <label>{{ __('Current password') }} <input type="password" wire:model="current_password" autocomplete="current-password"></label>
            @error('current_password')<p class="err">{{ $message }}</p>@enderror
            <label>{{ __('New password') }} <input type="password" wire:model="new_password" autocomplete="new-password"></label>
            @error('new_password')<p class="err">{{ $message }}</p>@enderror
            <label>{{ __('Confirm') }} <input type="password" wire:model="new_password_confirmation" autocomplete="new-password"></label>
            <button class="btn" type="submit">{{ __('Update password') }}</button>
        </form></section>
    <section class="card"><h2>{{ __('Email sign-in code (optional)') }}</h2>
        <p class="muted">{{ __('When this is on, signing in needs your password plus a 6-digit code we email you. It works without an authenticator app.') }}</p>
        @if(auth()->user()->login_otp_enabled)
            <p data-testid="otp-on">{{ __('Email sign-in codes are on.') }}</p>
            <button class="btn secondary" type="button" wire:click="toggleLoginOtp" data-testid="otp-toggle">{{ __('Turn off email codes') }}</button>
        @else
            <p data-testid="otp-off">{{ __('Email sign-in codes are off.') }}</p>
            <button class="btn" type="button" wire:click="toggleLoginOtp" data-testid="otp-toggle">{{ __('Use email codes at sign-in') }}</button>
        @endif
    </section>
    <section class="card"><h2>{{ __('Two-factor authentication (optional)') }}</h2>
        @if($enabled)
            <p>{{ __('Two-factor authentication is on.') }}</p>
            @if($newCodes)
                <div class="notice" data-testid="recovery-codes">
                    <strong>{{ __('Save these recovery codes now. They are shown only once.') }}</strong>
                    <p class="muted">{{ __('Each code works one time if you lose your authenticator device.') }}</p>
                    <ul class="cols-2-mono" dir="ltr">@foreach($newCodes as $c)<li>{{ $c }}</li>@endforeach</ul>
                </div>
            @endif
            <p data-testid="recovery-left">{{ trans_choice(':count recovery code left|:count recovery codes left', $codesLeft, ['count' => $codesLeft]) }}</p>
            @if($codesLeft === 0)<p class="err">{{ __('You have no recovery codes. Generate a set so you can get back in if you lose your device.') }}</p>@endif
            <form wire:submit="regenerateRecoveryCodes"><label>{{ __('Confirm with password') }} <input type="password" wire:model="regen_password" autocomplete="current-password" data-testid="regen-password"></label>
                @error('regen_password')<p class="err">{{ $message }}</p>@enderror
                <button class="btn secondary" type="submit" data-testid="recovery-regenerate">{{ $codesLeft ? __('Create new recovery codes (the old ones stop working)') : __('Create recovery codes') }}</button></form>
            <form wire:submit="disableTwoFactor"><label>{{ __('Confirm with password') }} <input type="password" wire:model="off_password" autocomplete="current-password" data-testid="off-password"></label>
                @error('off_password')<p class="err">{{ $message }}</p>@enderror
                <button class="btn danger" type="submit">{{ __('Turn off') }}</button></form>
        @elseif($pendingSecret)
            <p>{{ __('Add this key to your authenticator app, then enter a code:') }}</p>
            <p><code>{{ $pendingSecret }}</code></p>
            <p class="muted">{{ __('Or use this setup link:') }} <code>{{ $otpUri }}</code></p>
            <form wire:submit="confirmTwoFactor"><label>{{ __('6-digit code') }} <input type="text" inputmode="numeric" maxlength="6" wire:model="code"></label>
                @error('code')<p class="err">{{ $message }}</p>@enderror
                <button class="btn" type="submit">{{ __('Confirm') }}</button></form>
        @else
            <button class="btn" wire:click="startTwoFactor" type="button">{{ __('Set up two-factor') }}</button>
        @endif
    </section>
</div>
