<div>
    <h1>{{ __('Company enrichment reviews') }}</h1>
    <p class="muted">{{ __('Several entities share a company name. Nothing was auto-filled: pick the right entity to apply its data, or dismiss. Picking makes one real request to the source.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="review-message">{{ $message }}</p>@endif

    <div data-testid="review-list">
    @forelse($pending as $r)
        <section class="card" style="margin-bottom:12px">
            <h2 style="margin-top:0">{{ $r->company->name }} <span class="badge">{{ \App\Support\Labels::label('review_source', $r->source) }}</span></h2>
            <p class="muted">{{ $r->reason }}</p>
            <table>
                <thead><tr><th>{{ __('Entity') }}</th><th>{{ __('What the source says') }}</th><th></th></tr></thead>
                <tbody>
                @foreach($r->candidates as $c)
                    <tr>
                        <td><code>{{ $c['qid'] ?? $c['lei'] ?? '' }}</code></td>
                        <td>
                            {{ $c['label'] ?? $c['legal_name'] ?? '' }}
                            @if(!empty($c['description'])) · {{ $c['description'] }}@endif
                            @if(!empty($c['country'])) · {{ $c['country'] }}@endif
                            @if(!empty($c['city'])) · {{ $c['city'] }}@endif
                        </td>
                        <td><button type="button" wire:click="useCandidate({{ $r->id }}, '{{ $c['qid'] ?? $c['lei'] }}')" data-testid="use-{{ $c['qid'] ?? $c['lei'] }}">{{ __('Use this one') }}</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p><button type="button" wire:click="dismiss({{ $r->id }})" data-testid="dismiss-{{ $r->id }}">{{ __('Dismiss (store nothing)') }}</button></p>
        </section>
    @empty
        <p class="muted" data-testid="no-reviews">{{ __('No pending reviews.') }}</p>
    @endforelse
    </div>

    @if($done->isNotEmpty())
        <h2>{{ __('Recently resolved') }}</h2>
        <ul>
            @foreach($done as $r)<li class="muted">{{ $r->company->name }} ({{ \App\Support\Labels::label('review_source', $r->source) }}): {{ \App\Support\Labels::label('review', $r->status) }} {{ \App\Support\Dates::format($r->resolved_at) }}</li>@endforeach
        </ul>
    @endif
</div>
