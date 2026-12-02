<div>
    <h1>Job intelligence</h1>
    <p class="muted">Computed from the data we store. Remote eligibility is read from the posting text. The quality score measures how complete a posting is, not how good the job is. Reliability counts the last 30 days of recorded runs only.</p>
    <div class="card" data-testid="ji-eligibility"><h2>Remote eligibility ({{ number_format($total) }} jobs)</h2>
        <ul>@foreach(['confirmed_target' => 'Confirmed for Gulf/Egypt', 'location_only' => 'Location only', 'other_regions' => 'Other regions', 'unknown' => 'Unknown'] as $k => $label)
            <li>{{ $label }}: <strong>{{ number_format($elig[$k] ?? 0) }}</strong></li>@endforeach
            <li>Not remote: <strong>{{ number_format($elig[''] ?? 0) }}</strong></li></ul></div>
    <div class="card" data-testid="ji-freshness"><h2>Freshness (last seen)</h2>
        <ul><li>Last 7 days: <strong>{{ number_format((int) $fresh->d7) }}</strong></li><li>8 to 30 days: <strong>{{ number_format((int) $fresh->d30) }}</strong></li><li>Older than 30 days: <strong>{{ number_format((int) $fresh->older) }}</strong></li></ul></div>
    <div class="card" data-testid="ji-quality"><h2>Completeness score</h2>
        <ul><li>75 or more: <strong>{{ number_format((int) $quality->high) }}</strong></li><li>50 to 74: <strong>{{ number_format((int) $quality->mid) }}</strong></li><li>Below 50: <strong>{{ number_format((int) $quality->low) }}</strong></li><li>Not scored: <strong>{{ number_format((int) $quality->unscored) }}</strong></li><li>Average: <strong>{{ $quality->avg !== null ? round($quality->avg) : 'n/a' }}</strong></li></ul></div>
    <div class="card" data-testid="ji-sources"><h2>Source reliability</h2>
        <div class="table-wrap"><table><thead><tr><th>Source</th><th>Enabled</th><th>Runs</th><th>Success</th><th>Failures</th><th>Rate limited</th><th>Fetched</th><th>Created</th><th>Stored records</th><th>Last run</th></tr></thead><tbody>
        @foreach($sources as $s)<tr wire:key="s-{{ $s->id }}"><td>{{ $s->name }}</td><td>{{ $s->enabled ? 'yes' : 'no' }}</td><td>{{ $s->m->runs }}</td>
            <td>{{ $s->rate === null ? 'no runs' : $s->rate.'%' }}</td><td>{{ $s->m->fail }}</td><td>{{ $s->m->rl }}</td><td>{{ $s->m->fetched }}</td><td>{{ $s->m->created }}</td><td>{{ number_format($s->records) }}</td><td>{{ $s->last ?? 'never' }}</td></tr>@endforeach
        </tbody></table></div></div>
    <div class="card" data-testid="ji-runs"><h2>Recent import runs</h2>
        @forelse($runs as $r)<p>{{ $r->started_at }} · {{ $r->name }} · {{ $r->outcome }}@if($r->http_status) ({{ $r->http_status }})@endif · fetched {{ $r->fetched_count }}, created {{ $r->created_count }}</p>
        @empty<p class="muted">No import runs recorded.</p>@endforelse</div>
</div>
