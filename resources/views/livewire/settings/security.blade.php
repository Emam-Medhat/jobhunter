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
            <form wire:submit="disableTwoFactor"><label>{{ __('Confirm with password') }} <input type="password" wire:model="current_password"></label>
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
