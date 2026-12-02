<div>
    <h1>Failed jobs</h1>
    <p class="muted">Jobs that exhausted their attempts. Retry pushes the job back onto the queue; forget deletes only the failure record. Both are audit-logged.</p>
    @if($message)<p role="status" class="notice" data-testid="failed-jobs-message">{{ $message }}</p>@endif

    <div data-testid="failed-jobs-list">
    @forelse($jobs as $j)
        <section class="card" style="margin-bottom:12px">
            <h2 style="margin-top:0">#{{ $j['id'] }} {{ $j['job'] }} <span class="badge">{{ $j['queue'] }}</span></h2>
            <p class="muted">{{ $j['connection'] }} · failed {{ $j['failed_at'] }}</p>
            <pre class="muted" style="white-space:pre-wrap">{{ $j['exception'] }}</pre>
            <p>
                <button type="button" wire:click="retry({{ $j['id'] }})" data-testid="retry-{{ $j['id'] }}">Retry</button>
                <button type="button" wire:click="forget({{ $j['id'] }})" class="muted" data-testid="forget-{{ $j['id'] }}">Forget</button>
            </p>
        </section>
    @empty
        <p class="muted" data-testid="no-failed-jobs">No failed jobs.</p>
    @endforelse
    </div>
</div>
