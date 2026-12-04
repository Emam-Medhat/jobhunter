<div>
    <h1>{{ __('Reset your password') }}</h1>
    @if($sent)<p class="ok">{{ __('If that email has an account, a reset link is on its way.') }}</p>@endif
    <form wire:submit="send">
        <label>{{ __('Email') }} <input type="email" wire:model="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <button class="btn" type="submit">{{ __('Email reset link') }}</button>
    </form>
    <p class="muted"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
</div>
