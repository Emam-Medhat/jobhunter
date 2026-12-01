<div>
    <h1>Welcome, {{ auth()->user()->name }}</h1>
    <section class="cards">
        <div class="card"><span class="muted">Profile completion</span><strong class="big">{{ $completion }}%</strong>
            <div class="bar"><span style="width: {{ $completion }}%"></span></div>
            <a href="{{ route('profile') }}">Complete your profile</a></div>
        <div class="card"><span class="muted">Skills listed</span><strong class="big">{{ $profile?->skills()->count() ?? 0 }}</strong></div>
        <div class="card"><span class="muted">Jobs, matches, applications</span><p class="muted">These sections arrive in later phases. No job data exists yet.</p></div>
    </section>
</div>
