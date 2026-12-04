<div class="emp">
    <header class="page-head"><div><h1>{{ __('Candidates') }}</h1><p class="muted">{{ __('People who added one of your postings to their own pipeline. Nothing is sent to them from here.') }}</p></div></header>
    <section class="card" data-testid="employer-applicant-list">
        @forelse($rows as $r)
            <div class="dash-app">
                <div><strong>{{ $r->title ?: $r->job?->title }}</strong><small class="muted">{{ __('Stage') }}: {{ __(\App\Models\Application::STAGES[$r->stage] ?? $r->stage) }} &middot; {{ $r->updated_at?->diffForHumans() }}</small></div>
                <span class="chip">{{ __('Candidate #:id', ['id' => $r->user_id]) }}</span>
            </div>
        @empty
            <p class="muted">{{ __('No candidates yet.') }}</p>
        @endforelse
    </section>
</div>
