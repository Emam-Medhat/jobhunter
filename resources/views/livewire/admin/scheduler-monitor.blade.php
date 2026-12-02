<div>
    <h1>Scheduler monitoring</h1>
    @unless($anyRuns)
        <p class="notice" data-testid="scheduler-no-runs">No scheduled run has ever been recorded. The schedule only fires when the server's cron calls <code>php artisan schedule:run</code> every minute; that cron entry is not installed yet.</p>
    @endunless

    <section class="card" data-testid="scheduler-registered">
        <h2 style="margin-top:0">Registered schedule</h2>
        <table class="table"><thead><tr><th>Command</th><th>Cadence</th><th>Last recorded run</th><th>Status</th><th>Failures (7d)</th></tr></thead><tbody>
        @foreach($rows as $r)
            <tr>
                <td><code>{{ $r['command'] }}</code></td>
                <td>{{ $r['cadence'] }}</td>
                <td>{{ $r['last']?->finished_at?->toDateTimeString() ?? 'never recorded' }}</td>
                <td>{{ $r['last']?->status ?? '-' }}</td>
                <td>{{ $r['failures_7d'] }}</td>
            </tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="card" style="margin-top:12px" data-testid="scheduler-recent">
        <h2 style="margin-top:0">Recent recorded runs</h2>
        <table class="table"><thead><tr><th>When</th><th>Command</th><th>Status</th><th>Duration</th><th>Error</th></tr></thead><tbody>
        @forelse($recent as $r)
            <tr><td>{{ $r->finished_at?->toDateTimeString() }}</td><td><code>{{ $r->command }}</code></td><td>{{ $r->status }}</td>
                <td>{{ $r->duration_ms !== null ? $r->duration_ms.' ms' : '-' }}</td><td class="muted">{{ $r->error }}</td></tr>
        @empty
            <tr><td colspan="5" class="muted">Nothing recorded yet.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>
