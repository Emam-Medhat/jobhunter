<div>
    <h1>Choose a new password</h1>
    <form wire:submit="reset_password">
        <label>Email <input type="email" wire:model="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label>New password <input type="password" wire:model="password" autocomplete="new-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
        <label>Confirm password <input type="password" wire:model="password_confirmation" autocomplete="new-password" required></label>
        <button class="btn" type="submit">Reset password</button>
    </form>
</div>
