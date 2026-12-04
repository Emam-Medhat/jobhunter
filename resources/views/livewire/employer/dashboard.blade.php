<div class="emp">
    <header class="page-head">
        <div>
            <span class="eyebrow">{{ __('Employer') }}</span>
            <h1>{{ $company ? $company->name : __('Set up your company') }}</h1>
            <p class="muted">{{ $company ? __('Post roles, keep them current, and see who is tracking them.') : __('Create your company once, then post roles from here.') }}</p>
        </div>
        @if($company)
            <div class="dash-head-actions">
                <a class="btn" href="{{ route('employer.jobs') }}"><x-icon name="plus"/>{{ __('Post a job') }}</a>
                <a class="btn secondary" href="{{ route('employer.company') }}">{{ __('Company profile') }}</a>
            </div>
        @endif
    </header>

    @if(session('employer-ok'))<p class="ok" data-testid="employer-ok">{{ session('employer-ok') }}</p>@endif

    @if(! $company)
        <form wire:submit="createCompany" class="pf-card emp-create" data-testid="employer-create">
            <h2>{{ __('Your company') }}</h2>
            <p class="muted">{{ __('If your company is already in our directory, an administrator has to attach your account to it. We never guess a match.') }}</p>
            <div class="grid">
                <label>{{ __('Company name') }} <input type="text" wire:model="name" required></label>
                <label>{{ __('Website') }} <input type="url" wire:model="website" placeholder="{{ __('https://') }}"></label>
                <label>{{ __('Industry') }} <input type="text" wire:model="industry"></label>
                <label>{{ __('Country') }} <input type="text" wire:model="country"></label>
                <label>{{ __('City') }} <input type="text" wire:model="city"></label>
            </div>
            <label>{{ __('About the company') }} <textarea wire:model="about" rows="4"></textarea></label>
            @foreach(['name','website','industry','country','city','about'] as $f)@error($f)<p class="err">{{ $message }}</p>@enderror @endforeach
            <button class="btn" type="submit">{{ __('Create company') }}</button>
        </form>
    @else
        <section class="dash-stats">
            <div class="dash-stat"><span class="muted">{{ __('Live postings') }}</span><strong>{{ $activeJobs }}</strong><small>{{ __('visible to candidates') }}</small></div>
            <div class="dash-stat"><span class="muted">{{ __('All your postings') }}</span><strong>{{ $jobs->count() }}</strong><small>{{ __('including closed') }}</small></div>
            <div class="dash-stat"><span class="muted">{{ __('Candidates tracking') }}</span><strong>{{ $applicantCount }}</strong><small>{{ __('in their own pipeline') }}</small></div>
            <div class="dash-stat"><span class="muted">{{ __('Verified') }}</span><strong class="dash-yn">@if($company->isVerified())<x-icon name="check"/> {{ __('Verified') }}@else{{ __('Not verified') }}@endif</strong><small>{{ $company->isVerified() ? __('checked by staff') : __('staff have not verified this company yet') }}</small></div>
        </section>

        <div class="cols">
            <section class="card" data-testid="employer-jobs">
                <div class="card-head"><h2>{{ __('Your postings') }}</h2><a href="{{ route('employer.jobs') }}">{{ __('Manage') }} <span class="arrow" aria-hidden="true">&rarr;</span></a></div>
                @forelse($jobs as $j)
                    <div class="dash-app">
                        <div><a href="{{ route('jobs.show', $j) }}">{{ $j->title }}</a><small class="muted">{{ $j->location ?: __('No location') }}@if($j->workplace_type) &middot; {{ \App\Support\Labels::label('workplace', $j->workplace_type) }}@endif</small></div>
                        <span class="chip">{{ \App\Support\Labels::label('job', $j->status) }}</span>
                    </div>
                @empty
                    <p class="muted">{{ __('Nothing posted yet.') }} <a href="{{ route('employer.jobs') }}">{{ __('Post your first role') }}</a>.</p>
                @endforelse
            </section>
            <section class="card" data-testid="employer-applicants">
                <div class="card-head"><h2>{{ __('Recent candidates') }}</h2><a href="{{ route('employer.applicants') }}">{{ __('See all') }} <span class="arrow" aria-hidden="true">&rarr;</span></a></div>
                @forelse($applications as $a)
                    <div class="dash-app">
                        <div><strong>{{ $a->title ?: $a->job?->title }}</strong><small class="muted">{{ __(\App\Models\Application::STAGES[$a->stage] ?? $a->stage) }}</small></div>
                        <span class="chip">{{ $a->updated_at?->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="muted">{{ __('Nobody has tracked one of your roles yet.') }}</p>
                @endforelse
            </section>
        </div>
    @endif
</div>
