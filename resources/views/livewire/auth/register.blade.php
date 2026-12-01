<div>
    <h1>Create your account</h1>
    <form wire:submit="register">
        <label>Name <input type="text" wire:model="name" autocomplete="name" required></label>
        @error('name')<p class="err">{{ $message }}</p>@enderror
        <label>Email <input type="email" wire:model="email" autocomplete="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label>Password <input type="password" wire:model="password" autocomplete="new-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
        <label>Confirm password <input type="password" wire:model="password_confirmation" autocomplete="new-password" required></label>
        <button class="btn" type="submit">Register</button>
    </form>
    <p class="muted">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
</div>
