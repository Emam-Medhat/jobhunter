<div>
    <h1>{{ __('Analytics') }}</h1>
    <p class="muted">{{ __('Every number here is counted from the database as it is right now. Nothing is estimated.') }}</p>

    <div class="filters">
        <label>{{ __('Date range') }}
            <select wire:model.live="days" data-testid="analytics-days">
                @foreach([7, 14, 30, 90] as $d)
                    <option value="{{ $d }}">{{ $d }} {{ __('days') }}</option>
                @endforeach
            </select>
        </label>
        <p class="muted" data-testid="analytics-counted-at">{{ __('Counted at :time, cached for up to a minute.', ['time' => $countedAt]) }}</p>
    </div>

    <section class="cards" data-testid="analytics-users">
        <div class="card"><h2>{{ __('Users') }}</h2>
            <p><strong data-testid="metric-users-total">{{ $m['users']['total'] }}</strong> {{ __('total') }}</p>
            <p class="muted">{{ __('Last 7 days') }}: {{ $m['users']['new7'] }} &middot; {{ __('Last 30 days') }}: {{ $m['users']['new30'] }} &middot; {{ __('Email verified') }}: {{ $m['users']['verified'] }}</p>
        </div>
        <div class="card"><h2>{{ __('Jobs') }}</h2>
            <p><strong data-testid="metric-jobs-total">{{ $m['jobs']['total'] }}</strong> {{ __('in the catalogue') }}</p>
            <p class="muted">{{ __('Added in the last 7 days') }}: {{ $m['jobs']['new7'] }}</p>
        </div>
        <div class="card"><h2>{{ __('Applications') }}</h2>
            <p><strong data-testid="metric-applications-total">{{ $m['applications']['total'] }}</strong> {{ __('tracked by candidates') }}</p>
            <p class="muted">{{ __('Interviews still ahead') }}: {{ $m['applications']['interviewsUpcoming'] }}</p>
        </div>
        <div class="card"><h2>{{ __('Messages and posts') }}</h2>
            <p>{{ __('Messages') }}: {{ $m['activity']['messages'] }} &middot; {{ __('Posts') }}: {{ $m['activity']['posts'] }} &middot; {{ __('Companies') }}: {{ $m['activity']['companies'] }}</p>
        </div>
    </section>

    <section class="card" data-testid="analytics-stages">
        <h2>{{ __('Where applications sit') }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('Stage') }}</th><th>{{ __('Applications') }}</th></tr></thead>
            <tbody>
            @foreach($m['applications']['byStage'] as $stage => $count)
                <tr><td>{{ __(\App\Models\Application::STAGES[$stage] ?? $stage) }}</td><td data-testid="stage-{{ $stage }}">{{ $count }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="card" data-testid="analytics-jobs-status">
        <h2>{{ __('Jobs by status') }}</h2>
        @forelse($m['jobs']['byStatus'] as $status => $count)
            <p>{{ $status }}: {{ $count }}</p>
        @empty
            <p class="muted">{{ __('No jobs in the catalogue yet.') }}</p>
        @endforelse
    </section>

    <section class="card" data-testid="analytics-signups">
        <h2>{{ trans_choice('Signups, last :count day|Signups, last :count days', (int) $days, ['count' => $days]) }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('Day') }}</th><th>{{ __('Signups') }}</th></tr></thead>
            <tbody>
            @foreach($m['signups'] as $day => $count)
                <tr><td>{{ $day }}</td><td>{{ $count }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="card" data-testid="analytics-sources">
        <h2>{{ __('Jobs by source') }}</h2>
        @forelse($m['jobsBySource'] as $src)
            <p>{{ $src['name'] }} &middot; {{ $src['jobs'] }}</p>
        @empty
            <p class="muted">{{ __('No source records yet.') }}</p>
        @endforelse
    </section>

    <section class="card" data-testid="analytics-top-companies">
        <h2>{{ __('Companies with the most jobs') }}</h2>
        @forelse($m['topCompanies'] as $c)
            <p>{{ $c['name'] }} &middot; {{ $c['jobs'] }}</p>
        @empty
            <p class="muted">{{ __('No company has a job on file yet.') }}</p>
        @endforelse
    </section>
</div>
