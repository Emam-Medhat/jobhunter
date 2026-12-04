@props(['job', 'applied' => false])
@if($job->posted_by_user_id && ! $applied)
    <p class="muted applied-audience" data-testid="applied-audience">
        @if(auth()->user()?->profile_public)
            {{ __('If you mark this as applied, the employer will see that you marked it, with your name and public profile.') }}
        @else
            {{ __('If you mark this as applied, the employer will see that you marked it, as a candidate number only. Your profile is private.') }}
        @endif
    </p>
@endif
