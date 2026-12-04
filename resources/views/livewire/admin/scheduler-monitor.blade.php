<div>
    <h1>{{ __('Scheduler monitoring') }}</h1>
    @unless($anyRuns)
        <p class="notice" data-testid="scheduler-no-runs">{{ __('No scheduled run has ever been recorded. The schedule only fires when the server\'s cron calls') }} <code>{{ __('php artisan schedule:run') }}</code> {{ __('every minute; that cron entry is not installed yet.') }}</p>
    @endunless

    <section class="card" data-testid="scheduler-registered">
        <h2 style="margin-top:0">{{ __('Registered schedule') }}</h2>
        <table class="table"><thead><tr><th>{{ __('Command') }}</th><th>{{ __('Cadence') }}</th><th>{{ __('Last recorded run') }}</th><th>{{ __('Status') }}</th><th>{{ __('Failures (7d)') }}</th></tr></thead><tbody>
        @foreach($rows as $r)
            <tr>
                <td><code>{{ $r['command'] }}</code></td>
                <td>{{ $r['cadence'] }}</td>
                <td>{{ $r['last']?->finished_at?->toDateTimeString() ?? 'never recorded' }}</td>
                <td>{{ $r['last'] ? \App\Support\Labels::label('scheduler', $r['last']->status) : '-' }}</td>
                <td>{{ $r['failures_7d'] }}</td>
            </tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="card" style="margin-top:12px" data-testid="scheduler-recent">
        <h2 style="margin-top:0">{{ __('Recent recorded runs') }}</h2>
        <table class="table"><thead><tr><th>{{ __('When') }}</th><th>{{ __('Command') }}</th><th>{{ __('Status') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Error') }}</th></tr></thead><tbody>
        @forelse($recent as $r)
            <tr><td>{{ $r->finished_at?->toDateTimeString() }}</td><td><code>{{ $r->command }}</code></td><td>{{ \App\Support\Labels::label('scheduler', $r->status) }}</td>
                <td>{{ $r->duration_ms !== null ? $r->duration_ms.' ms' : '-' }}</td><td class="muted">{{ $r->error }}</td></tr>
        @empty
            <tr><td colspan="5" class="muted">{{ __('Nothing recorded yet.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>
