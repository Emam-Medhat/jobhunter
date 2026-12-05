<div>
    <h1>{{ __('Create your account') }}</h1>
    <form wire:submit="register">
        <span x-data x-init="$wire.set('timezone', (window.Intl && Intl.DateTimeFormat().resolvedOptions().timeZone) || '', false)" hidden></span>
        <label>{{ __('Name') }} <input type="text" wire:model="name" autocomplete="name" required></label>
        @error('name')<p class="err">{{ $message }}</p>@enderror
        <label>{{ __('Email') }} <input type="email" wire:model="email" autocomplete="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label>{{ __('Password') }} <input type="password" wire:model="password" autocomplete="new-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
        <label>{{ __('Confirm password') }} <input type="password" wire:model="password_confirmation" autocomplete="new-password" required></label>
        <button class="btn" type="submit">{{ __('Register') }}</button>
    </form>
    @if(session('social_error'))<p class="err" data-testid="social-error">{{ session('social_error') }}</p>@endif
    @include('partials.social-buttons')
    <p class="muted">{{ __('Already registered?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
</div>
