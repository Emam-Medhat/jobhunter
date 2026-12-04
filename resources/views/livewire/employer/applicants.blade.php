<div class="emp">
    <header class="page-head"><div><h1>{{ __('Candidates') }}</h1><p class="muted">{{ __('People who added one of your postings to their own pipeline. Nothing is sent to them from here.') }}</p><p class="muted" data-testid="self-reported-note">{{ __('Applied here means the candidate marked it themselves. It was not received through this site.') }}</p></div></header>
    <section class="card" data-testid="employer-applicant-list">
        @forelse($rows as $r)
            <div class="dash-app">
                <div><strong>{{ $r->title ?: $r->job?->title }}</strong><small class="muted">{{ __('Stage') }}: {{ __(\App\Models\Application::STAGES[$r->stage] ?? $r->stage) }} &middot; {{ $r->updated_at?->diffForHumans() }}</small></div>
                <span>
                    @if($r->user?->profile_public && $r->user->profile_slug)
                        <a href="{{ route('profile.public', $r->user->profile_slug) }}" data-testid="applicant-profile-{{ $r->id }}">{{ $r->user->name }}</a>
                    @else
                        <span class="chip" data-testid="applicant-private-{{ $r->id }}">{{ __('Candidate #:id', ['id' => $r->user_id]) }} &middot; {{ __('Private profile') }}</span>
                    @endif
                    @if($r->stage === 'withdrawn')<span class="chip" data-testid="applicant-withdrawn-{{ $r->id }}">{{ __('Withdrawn by the candidate') }}</span>
                    @elseif($r->stage !== 'wishlist')<span class="chip" data-testid="applicant-selfreported-{{ $r->id }}">{{ __('Self-reported by the candidate') }}</span>@endif
                </span>
            </div>
        @empty
            <p class="muted">{{ __('No candidates yet.') }}</p>
        @endforelse
    </section>
</div>
