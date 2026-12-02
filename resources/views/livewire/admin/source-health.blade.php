<div>
    <h1>Source monitoring</h1>
    <p class="muted">Real run health per source over the last 14 days (from source_health_metrics), plus current source state. Sources stay disabled until an admin enables them.</p>

    <table class="table" data-testid="source-health-table">
        <thead><tr><th>Source</th><th>State</th><th>Runs</th><th>OK</th><th>Failed</th><th>Rate-limited</th><th>Fetched</th><th>Created</th><th>Rejected</th><th>Last error</th></tr></thead>
        <tbody>
        @foreach($sources as $row)
            @php($s = $row['source']) @php($m = $row['m'])
            <tr>
                <td>{{ $s->name }}</td>
                <td>
                    <span class="badge">{{ $s->enabled ? 'enabled' : 'disabled' }}</span>
                    @if($s->credentials_status !== 'not_required')<span class="badge">{{ $s->credentials_status }}</span>@endif
                    @if($s->retry_after_until && $s->retry_after_until->isFuture())<span class="badge">backing off until {{ $s->retry_after_until->toTimeString() }}</span>@endif
                </td>
                <td>{{ $m->runs ?? 0 }}</td><td>{{ $m->successes ?? 0 }}</td><td>{{ $m->failures ?? 0 }}</td>
                <td>{{ $m->rate_limited ?? 0 }}</td><td>{{ $m->fetched ?? 0 }}</td><td>{{ $m->created ?? 0 }}</td><td>{{ $m->rejected ?? 0 }}</td>
                <td class="muted">{{ \Illuminate\Support\Str::limit($s->last_error, 60) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
