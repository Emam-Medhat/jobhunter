{{-- Third-party sign-in, shared by the sign-in and registration pages.
     A provider shows up only when its client id and secret are in the environment: an unconfigured
     host shows the password form alone rather than a button that cannot work. --}}
@php
    $socialProviders = collect(config('oauth.providers', []))->filter(
        fn ($spec, $key) => \App\Http\Controllers\Auth\SocialAuthController::configured((string) ($spec['driver'] ?? ''))
    );
@endphp

@if($socialProviders->isNotEmpty())
    <div class="social-login" data-testid="social-login">
        <p class="social-or">{{ __('or continue with') }}</p>
        <div class="social-row">
            @foreach($socialProviders as $key => $spec)
                <a class="social-btn" href="{{ route('social.redirect', $key) }}" rel="nofollow"
                   aria-label="{{ __('Sign in with :provider', ['provider' => $spec['label']]) }}"
                   data-testid="social-{{ $key }}">
                    <span class="social-icon" aria-hidden="true">{!! \App\Support\SocialIcons::svg($key) !!}</span>
                    <span class="social-name">{{ $spec['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif
