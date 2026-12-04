<div>
    <h1>{{ __('Blocked people') }}</h1>
    @if($message)<p role="status" class="notice" data-testid="blocked-message">{{ $message }}</p>@endif
    <section class="card">
        <p class="muted">{{ __('Blocking works both ways: neither of you can send the other a message, and neither of you sees the other\'s posts.') }}</p>
        @forelse($blocks as $b)
            <div class="repeat" wire:key="block-{{ $b->id }}" data-testid="block-row-{{ $b->id }}" style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
                <strong>{{ $b->blocked?->displayName() ?? __('Unknown') }}</strong>
                <span class="muted">{{ $b->created_at?->format('Y-m-d') }}</span>
                <button type="button" class="btn secondary" wire:click="unblock({{ $b->id }})" data-testid="unblock-{{ $b->id }}">{{ __('Unblock') }}</button>
            </div>
        @empty
            <p class="muted" data-testid="blocked-empty">{{ __('You have not blocked anyone.') }}</p>
        @endforelse
    </section>
</div>
