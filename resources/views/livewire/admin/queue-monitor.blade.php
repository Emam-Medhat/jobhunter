<div>
    <h1>Queue monitoring</h1>
    <p class="muted">Live read of the queue tables ({{ config('queue.default') }} driver).</p>

    <section class="card" data-testid="queue-summary" style="margin-bottom:12px">
        <p>
            <span class="badge">{{ $pendingCount }} pending</span>
            <span class="badge">{{ $reservedCount }} reserved</span>
            <span class="badge">{{ $failedCount }} failed</span>
            @if($oldestAge)<span class="muted"> · oldest pending job is {{ $oldestAge }} old</span>@endif
        </p>
    </section>

    <section class="card" data-testid="queue-pending">
        <h2 style="margin-top:0">Pending jobs</h2>
        <table class="table"><thead><tr><th>ID</th><th>Queue</th><th>Job</th><th>Attempts</th><th>Age</th></tr></thead><tbody>
        @forelse($pending as $j)
            <tr><td>{{ $j['id'] }}</td><td>{{ $j['queue'] }}</td><td>{{ $j['job'] }}</td><td>{{ $j['attempts'] }}</td><td>{{ $j['age'] }}</td></tr>
        @empty
            <tr><td colspan="5" class="muted">No pending jobs.</td></tr>
        @endforelse
        </tbody></table>
    </section>

    <section class="card" style="margin-top:12px" data-testid="queue-batches">
        <h2 style="margin-top:0">Recent batches</h2>
        <table class="table"><thead><tr><th>ID</th><th>Name</th><th>Jobs</th><th>Failed</th><th>Created</th></tr></thead><tbody>
        @forelse($batches as $b)
            <tr><td>{{ $b->id }}</td><td>{{ $b->name }}</td><td>{{ $b->total_jobs }}</td><td>{{ $b->failed_jobs }}</td><td>{{ \Carbon\Carbon::createFromTimestamp($b->created_at)->toDateTimeString() }}</td></tr>
        @empty
            <tr><td colspan="5" class="muted">No batches recorded.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>
