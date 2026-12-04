<div>
    <h1>{{ __('Saved searches') }}</h1>
    <p class="muted">{{ __('Save a search from the Jobs page. Alerts only list jobs that arrive after the previous alert; choose Off to keep a search without alerts.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="saved-searches-message">{{ $message }}</p>@endif
    <div data-testid="saved-search-list">
        @forelse($searches as $s)
            <article class="card" style="margin-bottom:10px" data-testid="saved-search-{{ $s->id }}">
                <strong>{{ $s->name }}</strong>
                <p class="muted" style="margin:4px 0">{{ $s->summary() }}</p>
                <p class="muted" style="margin:4px 0">
                    {{ __('Alert frequency') }}:
                    @foreach(['off' => __('Off'), 'daily' => __('Daily'), 'weekly' => __('Weekly')] as $f => $label)
                        <button type="button" wire:click="setFrequency({{ $s->id }}, '{{ $f }}')" aria-pressed="{{ $s->frequency === $f ? 'true' : 'false' }}" data-testid="freq-{{ $f }}-{{ $s->id }}">{{ $label }}</button>
                    @endforeach
                </p>
                <p class="muted" style="margin:4px 0">
                    <a href="{{ $s->url() }}" data-testid="view-{{ $s->id }}">{{ __('View results') }}</a>
                    · {{ __('Last sent') }}: {{ $s->last_sent_at ? \App\Support\Dates::format($s->last_sent_at) : __('never') }}
                    · <button type="button" class="link" wire:click="delete({{ $s->id }})" data-testid="delete-{{ $s->id }}">{{ __('Delete') }}</button>
                </p>
            </article>
        @empty
            <p class="muted" data-testid="no-saved-searches">{{ __('No saved searches yet.') }}</p>
        @endforelse
    </div>
</div>
