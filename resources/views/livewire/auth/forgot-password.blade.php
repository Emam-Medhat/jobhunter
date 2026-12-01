<div>
    <h1>Reset your password</h1>
    @if($sent)<p class="ok">If that email has an account, a reset link is on its way.</p>@endif
    <form wire:submit="send">
        <label>Email <input type="email" wire:model="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <button class="btn" type="submit">Email reset link</button>
    </form>
    <p class="muted"><a href="{{ route('login') }}">Back to sign in</a></p>
</div>
