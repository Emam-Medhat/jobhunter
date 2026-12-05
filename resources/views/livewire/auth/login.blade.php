<div>
    <h1>{{ __('Sign in') }}</h1>
    @if(session('status'))<p class="ok">{{ session('status') }}</p>@endif
    <form wire:submit="login">
        <label>{{ __('Email') }} <input type="email" wire:model="email" autocomplete="email" required></label>
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label>{{ __('Password') }} <input type="password" wire:model="password" autocomplete="current-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
        <label class="inline"><input type="checkbox" wire:model="remember"> {{ __('Remember me') }}</label>
        <button class="btn" type="submit">{{ __('Sign in') }}</button>
    </form>
    @if(session('social_error'))<p class="err" data-testid="social-error">{{ session('social_error') }}</p>@endif
    @include('partials.social-buttons')
    <p class="muted"><a href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a> · <a href="{{ route('register') }}">{{ __('Create account') }}</a></p>
</div>
