<div data-testid="admin-verifications">
    <h1>{{ __('Employer verification requests') }}</h1>
    @if($message)<p role="status" class="notice" data-testid="verification-admin-message">{{ $message }}</p>@endif
    <p class="muted">{{ __('Approving a request is the only thing that marks a company as verified.') }}</p>

    <label>{{ __('Note for the employer (optional)') }}
        <input type="text" maxlength="500" wire:model="note" data-testid="verification-admin-note">
    </label>

    <section class="card">
        <h2>{{ __('Waiting for review') }}</h2>
        @forelse($pending as $r)
            <article class="repeat" wire:key="verification-{{ $r->id }}" data-testid="verification-row-{{ $r->id }}" style="display:block">
                <strong>{{ $r->company?->name ?? __('Unknown company') }}</strong>
                <span class="muted">{{ $r->requester?->name }} &middot; {{ $r->created_at?->format('Y-m-d H:i') }}</span>
                @if($r->message)<p>{{ $r->message }}</p>@endif
                <div style="display:flex;gap:.5rem">
                    <button type="button" class="btn" wire:click="approve({{ $r->id }})" data-testid="approve-{{ $r->id }}">{{ __('Approve') }}</button>
                    <button type="button" class="btn secondary" wire:click="reject({{ $r->id }})" data-testid="reject-{{ $r->id }}">{{ __('Reject') }}</button>
                </div>
            </article>
        @empty
            <p class="muted" data-testid="verifications-empty">{{ __('No requests are waiting.') }}</p>
        @endforelse
    </section>

    <section class="card">
        <h2>{{ __('Recently decided') }}</h2>
        @forelse($decided as $r)
            <p wire:key="decided-{{ $r->id }}" data-testid="decided-{{ $r->id }}">
                <strong>{{ $r->company?->name }}</strong>
                <span class="muted">{{ \App\Support\Labels::label('verification', $r->status) }} &middot; {{ $r->reviewer?->name }} &middot; {{ $r->reviewed_at?->format('Y-m-d') }}</span>
                @if($r->admin_note) <span class="muted">&ldquo;{{ $r->admin_note }}&rdquo;</span>@endif
            </p>
        @empty
            <p class="muted">{{ __('Nothing decided yet.') }}</p>
        @endforelse
    </section>
</div>
