<div>
    <h1>Sign in</h1>
    @if(session('status'))<p class="ok">{{ session('status') }}</p>@endif
    <form wire:submit="login">
        <label>Email <input type="email" wire:model="email" autocomplete="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label>Password <input type="password" wire:model="password" autocomplete="current-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
        <label class="inline"><input type="checkbox" wire:model="remember"> Remember me</label>
        <button class="btn" type="submit">Sign in</button>
    </form>
    <p class="muted"><a href="{{ route('password.request') }}">Forgot password?</a> · <a href="{{ route('register') }}">Create account</a></p>
</div>
