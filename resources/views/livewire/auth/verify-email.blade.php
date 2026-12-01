<div>
    <h1>Verify your email</h1>
    <p>We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Open it to continue.</p>
    @if($sent)<p class="ok">A new link was sent.</p>@endif
    @error('resend')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" wire:click="resend" type="button">Resend email</button>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="link" type="submit">Log out</button></form>
</div>
