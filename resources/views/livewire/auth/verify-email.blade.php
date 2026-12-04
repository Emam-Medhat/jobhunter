<div>
    <h1>{{ __('Verify your email') }}</h1>
    <p>{{ __('We sent a verification link to') }} <strong>{{ auth()->user()->email }}</strong>{{ __('. Open it to continue.') }}</p>
    @if($sent)<p class="ok">{{ __('A new link was sent.') }}</p>@endif
    @error('resend')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" wire:click="resend" type="button">{{ __('Resend email') }}</button>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="link" type="submit">{{ __('Log out') }}</button></form>
</div>
