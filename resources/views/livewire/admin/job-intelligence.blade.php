<div>
    <h1>Job intelligence</h1>
    <p class="muted">Computed from the data we store. Remote eligibility is read from the posting text and is not verified by the employer. Completeness (fields filled in), quality (trust signals) and matching (fit for one candidate) are three separate scores. Reliability uses the last 30 days of recorded runs and gives no verdict below 20 runs.</p>
    <div class="card" data-testid="ji-eligibility"><h2>Remote eligibility ({{ number_format($total) }} jobs)</h2>
        <ul>@foreach(['explicit_allowed' => 'Description explicitly allows candidates in a target country', 'country_mentioned' => 'Remote label names a target country (no explicit allowance)', 'location_only' => 'Location only', 'other_regions' => 'Other regions', 'unknown' => 'Unknown'] as $k => $label)
            <li>{{ $label }}: <strong>{{ number_format($elig[$k] ?? 0) }}</strong></li>@endforeach
            <li>Not remote: <strong>{{ number_format($elig[''] ?? 0) }}</strong></li></ul></div>
    <div class="card" data-testid="ji-freshness"><h2>Freshness (last seen)</h2>
        <ul><li>Last 7 days: <strong>{{ number_format((int) $fresh->d7) }}</strong></li><li>8 to 30 days: <strong>{{ number_format((int) $fresh->d30) }}</strong></li><li>Older than 30 days: <strong>{{ number_format((int) $fresh->older) }}</strong></li></ul></div>
    <div class="card" data-testid="ji-quality"><h2>Completeness score (fields filled in)</h2>
        <ul><li>75 or more: <strong>{{ number_format((int) $quality->high) }}</strong></li><li>50 to 74: <strong>{{ number_format((int) $quality->mid) }}</strong></li><li>Below 50: <strong>{{ number_format((int) $quality->low) }}</strong></li><li>Not scored: <strong>{{ number_format((int) $quality->unscored) }}</strong></li><li>Average: <strong>{{ $quality->avg !== null ? round($quality->avg) : 'n/a' }}</strong></li></ul>
        <h2>Quality score (trust signals)</h2>
        <ul><li>75 or more: <strong>{{ number_format((int) $quality->qhigh) }}</strong></li><li>50 to 74: <strong>{{ number_format((int) $quality->qmid) }}</strong></li><li>Below 50: <strong>{{ number_format((int) $quality->qlow) }}</strong></li><li>Average: <strong>{{ $quality->qavg !== null ? round($quality->qavg) : 'n/a' }}</strong></li></ul></div>
    <div class="card" data-testid="ji-sources"><h2>Source reliability</h2>
        <div class="table-wrap"><table><thead><tr><th>Source</th><th>Enabled</th><th>Runs (30d)</th><th>Success</th><th>Failure</th><th>Rate limited</th><th>Consecutive failures</th><th>Median / p95 run time</th><th>Last success</th><th>Verdict</th><th>Stored records</th></tr></thead><tbody>
        @foreach($sources as $s)<tr wire:key="s-{{ $s->id }}"><td>{{ $s->name }}</td><td>{{ $s->enabled ? 'yes' : 'no' }}</td><td>{{ $s->r['runs'] }}</td>
            <td>{{ $s->r['success_rate'] === null ? 'no runs' : $s->r['success_rate'].'%' }}</td><td>{{ $s->r['failure_rate'] === null ? 'no runs' : $s->r['failure_rate'].'%' }}</td><td>{{ $s->r['rate_limited'] }}</td><td>{{ $s->r['consecutive_failures'] }}</td>
            <td>{{ $s->r['latency_median_s'] === null ? 'n/a' : $s->r['latency_median_s'].' s / '.$s->r['latency_p95_s'].' s' }}</td><td>{{ $s->r['last_success_at'] ?? 'never' }}</td><td>{{ $s->r['verdict'] }}</td><td>{{ number_format($s->records) }}</td></tr>@endforeach
        </tbody></table></div></div>
    <div class="card" data-testid="ji-runs"><h2>Recent import runs</h2>
        @forelse($runs as $r)<p>{{ $r->started_at }} · {{ $r->name }} · {{ $r->outcome }}@if($r->http_status) ({{ $r->http_status }})@endif · fetched {{ $r->fetched_count }}, created {{ $r->created_count }}</p>
        @empty<p class="muted">No import runs recorded.</p>@endforelse</div>
</div>
