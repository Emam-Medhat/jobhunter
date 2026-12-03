<div>
    <h1>Notifications</h1>
    <p><button type="button" wire:click="markAllRead" data-testid="mark-all-read">Mark all read</button></p>
    <div data-testid="notification-list">
        @forelse($rows as $n)
            <article class="card" style="margin-bottom:10px;{{ $n->read_at ? '' : 'border-left:3px solid var(--primary, #6c5ce7)' }}">
                @if(($n->data['kind'] ?? '') === 'matches_digest')
                    <strong>New recommended jobs ({{ $n->data['count'] ?? 0 }})</strong>
                    <ul style="margin:6px 0 0">@foreach($n->data['matches'] ?? [] as $m)<li>{{ $m['title'] }} at {{ $m['company'] }} (match {{ $m['score'] }}%)</li>@endforeach</ul>
                @elseif(($n->data['kind'] ?? '') === 'company_watch_alert')
                    <strong>{{ $n->data['count'] ?? 0 }} new jobs at companies you watch</strong>
                    <ul style="margin:6px 0 0">@foreach($n->data['jobs'] ?? [] as $j)<li>{{ $j['title'] }} at {{ $j['company'] }}</li>@endforeach</ul>
                    <p style="margin:4px 0 0"><a href="/companies?view=watching">See your watched companies</a></p>
                @elseif(($n->data['kind'] ?? '') === 'saved_search_alert')
                    <strong>{{ $n->data['count'] ?? 0 }} new jobs match &quot;{{ $n->data['name'] ?? '' }}&quot;</strong>
                    <ul style="margin:6px 0 0">@foreach($n->data['jobs'] ?? [] as $j)<li>{{ $j['title'] }} at {{ $j['company'] }}</li>@endforeach</ul>
                    <p style="margin:4px 0 0"><a href="{{ $n->data['url'] ?? '/jobs' }}">View matching jobs</a></p>
                @elseif(($n->data['kind'] ?? '') === 'followup_due')
                    <strong>Follow-ups due ({{ $n->data['count'] ?? 0 }})</strong>
                    <ul style="margin:6px 0 0">@foreach($n->data['items'] ?? [] as $i)<li>{{ $i['title'] }} at {{ $i['company'] }}: {{ $i['next_action'] }} (due {{ $i['due'] }})</li>@endforeach</ul>
                    @if($n->data['stale'] ?? [])
                        <strong>Waiting with no follow-up scheduled</strong>
                        <ul style="margin:6px 0 0">@foreach($n->data['stale'] as $i)<li>{{ $i['title'] }} at {{ $i['company'] }} ({{ $i['stage'] }}, {{ $i['days'] }} days)</li>@endforeach</ul>
                    @endif
                @else
                    <strong>Notification</strong>
                @endif
                <p class="muted" style="margin:4px 0 0">{{ $n->created_at->toDayDateTimeString() }}@if($n->read_at) · read @else · unread @endif</p>
            </article>
        @empty
            <p class="muted">No notifications yet.</p>
        @endforelse
    </div>
    {{ $rows->links() }}
</div>
