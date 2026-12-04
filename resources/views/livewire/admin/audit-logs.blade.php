<div>
    <h1>{{ __('Audit logs') }}</h1>
    @if($logs->isEmpty())<p class="muted" data-testid="audit-empty">{{ __('No audit entries yet.') }}</p>@endif
    <table class="table"><thead><tr><th>{{ __('When') }}</th><th>{{ __('Actor') }}</th><th>{{ __('Action') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Reason') }}</th><th>{{ __('IP') }}</th></tr></thead><tbody>
    @foreach($logs as $l)
        <tr><td>{{ $l->created_at }}</td><td>{{ $l->actor?->email ?? 'system' }}</td><td>{{ $l->action }}</td>
            <td>{{ $l->subject_type }} {{ $l->subject_id }}</td><td data-testid="audit-reason">{{ $l->metadata['reason'] ?? '' }}@if(! empty($l->metadata['ticket'])) <span class="muted" data-testid="audit-ticket">({{ __('Ticket:') }} <bdi dir="ltr">{{ $l->metadata['ticket'] }}</bdi>)</span>@endif</td><td>{{ $l->ip_address }}</td></tr>
    @endforeach
    </tbody></table>
    {{ $logs->links() }}
</div>
