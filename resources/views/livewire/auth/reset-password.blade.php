<div>
    <h1>{{ __('Choose a new password') }}</h1>
    <form wire:submit="reset_password">
        <label>{{ __('Email') }} <input type="email" wire:model="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label>{{ __('New password') }} <input type="password" wire:model="password" autocomplete="new-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
        <label>{{ __('Confirm password') }} <input type="password" wire:model="password_confirmation" autocomplete="new-password" required></label>
        <button class="btn" type="submit">{{ __('Reset password') }}</button>
    </form>
</div>
