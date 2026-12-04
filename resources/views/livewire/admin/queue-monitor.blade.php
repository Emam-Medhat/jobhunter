<div>
    <h1>{{ __('Queue monitoring') }}</h1>
    <p class="muted">{{ __('Live read of the queue tables (') }}{{ config('queue.default') }} {{ __('driver).') }}</p>

    <section class="card" data-testid="queue-summary" style="margin-bottom:12px">
        <p>
            <span class="badge">{{ $pendingCount }} {{ __('pending') }}</span>
            <span class="badge">{{ $reservedCount }} {{ __('reserved') }}</span>
            <span class="badge">{{ $failedCount }} {{ __('failed') }}</span>
            @if($oldestAge)<span class="muted"> {{ __('· oldest pending job is') }} {{ $oldestAge }} {{ __('old') }}</span>@endif
        </p>
    </section>

    <section class="card" data-testid="queue-pending">
        <h2 style="margin-top:0">{{ __('Pending jobs') }}</h2>
        <table class="table"><thead><tr><th>{{ __('ID') }}</th><th>{{ __('Queue') }}</th><th>{{ __('Job') }}</th><th>{{ __('Attempts') }}</th><th>{{ __('Age') }}</th></tr></thead><tbody>
        @forelse($pending as $j)
            <tr><td>{{ $j['id'] }}</td><td>{{ $j['queue'] }}</td><td>{{ $j['job'] }}</td><td>{{ $j['attempts'] }}</td><td>{{ $j['age'] }}</td></tr>
        @empty
            <tr><td colspan="5" class="muted">{{ __('No pending jobs.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>

    <section class="card" style="margin-top:12px" data-testid="queue-batches">
        <h2 style="margin-top:0">{{ __('Recent batches') }}</h2>
        <table class="table"><thead><tr><th>{{ __('ID') }}</th><th>{{ __('Name') }}</th><th>{{ __('Jobs') }}</th><th>{{ __('Failed') }}</th><th>{{ __('Created') }}</th></tr></thead><tbody>
        @forelse($batches as $b)
            <tr><td>{{ $b->id }}</td><td>{{ $b->name }}</td><td>{{ $b->total_jobs }}</td><td>{{ $b->failed_jobs }}</td><td>{{ \Carbon\Carbon::createFromTimestamp($b->created_at)->toDateTimeString() }}</td></tr>
        @empty
            <tr><td colspan="5" class="muted">{{ __('No batches recorded.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>
