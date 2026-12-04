<div>
    <h1>{{ __('Enter your sign-in code') }}</h1>
    <p class="muted">{{ __('We sent a 6-digit code to :email. It works once and expires in 10 minutes.', ['email' => $email]) }}</p>
    @if($message)<p class="ok" role="status" data-testid="otp-message">{{ $message }}</p>@endif
    <form wire:submit="verify">
        <label>{{ __('Code') }}
            <input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" data-testid="otp-code">
        </label>
        @error('code')<p class="err">{{ $message }}</p>@enderror
        <button class="btn" type="submit" data-testid="otp-verify">{{ __('Verify and sign in') }}</button>
    </form>
    <p class="muted">
        <button type="button" class="link" wire:click="resend" data-testid="otp-resend">{{ __('Send a new code') }}</button>
    </p>
</div>
