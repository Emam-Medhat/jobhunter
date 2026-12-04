<div class="emp">
    <header class="page-head">
        <div><h1>{{ __('Your postings') }}</h1><p class="muted">{{ $company?->name }}</p></div>
    </header>
    @if(session('employer-ok'))<p class="ok">{{ session('employer-ok') }}</p>@endif

    @if(! $company)
        <p class="notice" role="status" data-testid="employer-needs-company">{{ __('Create your company first, then you can post roles.') }} <a href="{{ route('employer.dashboard') }}">{{ __('Set up your company') }}</a></p>
    @else
    <form wire:submit="post" class="pf-card" data-testid="employer-post-form">
        <h2>{{ $editingId ? __('Edit job') : __('Post a job') }}</h2>
        <div class="grid">
            <label>{{ __('Job title') }} <input type="text" wire:model="title" required></label>
            <label>{{ __('Location') }} <input type="text" wire:model="location" placeholder="{{ __('City, country, or Remote') }}"></label>
            <label>{{ __('Workplace') }}
                <select wire:model="workplace_type"><option value="onsite">{{ \App\Support\Labels::label('workplace', 'onsite') }}</option><option value="remote">{{ \App\Support\Labels::label('workplace', 'remote') }}</option><option value="hybrid">{{ \App\Support\Labels::label('workplace', 'hybrid') }}</option></select></label>
            <label>{{ __('Job type') }}
                <select wire:model="employment_type"><option value="full_time">{{ \App\Support\Labels::label('employment', 'full_time') }}</option><option value="part_time">{{ \App\Support\Labels::label('employment', 'part_time') }}</option><option value="contract">{{ \App\Support\Labels::label('employment', 'contract') }}</option><option value="internship">{{ \App\Support\Labels::label('employment', 'internship') }}</option><option value="freelance">{{ \App\Support\Labels::label('employment', 'freelance') }}</option></select></label>
            <label>{{ __('Salary from') }} <input type="number" min="0" wire:model="salary_min"></label>
            <label>{{ __('Salary to') }} <input type="number" min="0" wire:model="salary_max"></label>
            <label>{{ __('Currency (ISO)') }} <input type="text" maxlength="3" wire:model="salary_currency"></label>
            <label>{{ __('Application URL') }} <input type="url" wire:model="application_url" placeholder="{{ __('https://') }}" required></label>
        </div>
        <label>{{ __('Description') }} <textarea wire:model="description" rows="8" required></textarea></label>
        @error('title')<p class="err">{{ $message }}</p>@enderror
        @error('description')<p class="err">{{ $message }}</p>@enderror
        @error('application_url')<p class="err">{{ $message }}</p>@enderror
        @error('salary_max')<p class="err">{{ $message }}</p>@enderror
        <button class="btn" type="submit" data-testid="employer-post-submit">{{ $editingId ? __('Save changes') : __('Publish job') }}</button>
        @if($editingId)<button type="button" class="btn secondary" wire:click="cancelEdit" data-testid="employer-edit-cancel">{{ __('Cancel') }}</button>@endif
    </form>
    @endif

    <section class="card" data-testid="employer-job-list">
        <h2>{{ __('Posted jobs') }}</h2>
        @forelse($jobs as $j)
            <div class="dash-app">
                <div><a href="{{ route('jobs.show', $j) }}">{{ $j->title }}</a><small class="muted">{{ $j->location ?: __('No location') }}@if($j->workplace_type) &middot; {{ \App\Support\Labels::label('workplace', $j->workplace_type) }}@endif &middot; {{ $j->published_at?->toFormattedDateString() }}</small></div>
                <div class="emp-row-actions">
                    <span class="chip">{{ \App\Support\Labels::label('job', $j->status) }}</span>
                    <button type="button" wire:click="startEdit({{ $j->id }})" data-testid="edit-job-{{ $j->id }}">{{ __('Edit') }}</button>
                    <button type="button" wire:click="toggleStatus({{ $j->id }})" data-testid="toggle-job-{{ $j->id }}">{{ $j->status === 'active' ? __('Close') : __('Reopen') }}</button>
                </div>
            </div>
        @empty
            <p class="muted">{{ __('No postings yet.') }}</p>
        @endforelse
    </section>
</div>
