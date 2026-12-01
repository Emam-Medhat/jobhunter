<div>
    <h1>Job sources</h1>
    <p class="muted">A source runs on schedule only when it is enabled here. Limits marked "provider" come from the provider's documentation. Limits marked "ours" are conservative choices we made and are not provider limits.</p>
    @if($message)<p role="status" class="notice" data-testid="source-message">{{ $message }}</p>@endif
    <table class="table"><thead><tr><th>Source</th><th>Status</th><th>Credentials</th><th>Limit</th><th>Last success</th><th>Last error</th><th>Next run</th><th></th></tr></thead><tbody>
    @foreach($sources as $s)
        <tr wire:key="src-{{ $s->id }}" data-source="{{ $s->key }}">
            <td><strong>{{ $s->name }}</strong></td>
            <td>{{ $s->status }} / <span data-testid="enabled-{{ $s->key }}">{{ $s->enabled ? 'enabled' : 'disabled' }}</span></td>
            <td>{{ str_replace('_', ' ', $s->credentials_status) }}</td>
            <td>{{ $s->max_requests_per_day ? $s->max_requests_per_day.'/day' : 'none set' }}, every {{ $s->poll_interval_minutes }} min
                ({{ $s->limit_basis === 'documented' ? 'provider' : 'ours' }})<br><small class="muted">{{ $s->limit_note }}</small></td>
            <td>{{ $s->last_success_at?->toDateTimeString() ?? 'never' }}</td>
            <td>{{ $s->last_error ?: 'none' }}@if($s->retry_after_until?->isFuture())<br><small>Waiting until {{ $s->retry_after_until->toDateTimeString() }} (provider asked us to wait)</small>@endif</td>
            <td>{{ $s->enabled ? $s->nextRunAt()?->toDateTimeString() : 'not scheduled' }}</td>
            <td><button type="button" wire:click="toggle({{ $s->id }})">{{ $s->enabled ? 'Disable' : 'Enable' }}</button></td>
        </tr>
    @endforeach
    </tbody></table>
</div>
