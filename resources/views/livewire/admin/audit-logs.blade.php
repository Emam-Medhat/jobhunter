<div>
    <h1>Audit logs</h1>
    <table class="table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Subject</th><th>IP</th></tr></thead><tbody>
    @foreach($logs as $l)
        <tr><td>{{ $l->created_at }}</td><td>{{ $l->actor?->email ?? 'system' }}</td><td>{{ $l->action }}</td>
            <td>{{ $l->subject_type }} {{ $l->subject_id }}</td><td>{{ $l->ip_address }}</td></tr>
    @endforeach
    </tbody></table>
    {{ $logs->links() }}
</div>
