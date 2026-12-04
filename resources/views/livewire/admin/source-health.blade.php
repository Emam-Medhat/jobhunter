<div>
    <h1>{{ __('Source monitoring') }}</h1>
    <p class="muted">{{ __('Real run health per source over the last 14 days (from source_health_metrics), plus current source state. Sources stay disabled until an admin enables them.') }}</p>

    <table class="table" data-testid="source-health-table">
        <thead><tr><th>{{ __('Source') }}</th><th>{{ __('State') }}</th><th>{{ __('Runs') }}</th><th>{{ __('OK') }}</th><th>{{ __('Failed') }}</th><th>{{ __('Rate-limited') }}</th><th>{{ __('Fetched') }}</th><th>{{ __('Created') }}</th><th>{{ __('Rejected') }}</th><th>{{ __('Last error') }}</th></tr></thead>
        <tbody>
        @foreach($sources as $row)
            @php($s = $row['source']) @php($m = $row['m'])
            <tr>
                <td>{{ $s->name }}</td>
                <td>
                    <span class="badge">{{ $s->enabled ? __('enabled') : __('disabled') }}</span>
                    @if($s->credentials_status !== 'not_required')<span class="badge">{{ \App\Support\Labels::label('credentials', $s->credentials_status) }}</span>@endif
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
