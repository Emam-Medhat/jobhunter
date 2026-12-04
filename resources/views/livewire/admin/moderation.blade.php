<div data-testid="moderation">
    <header class="page-head">
        <div>
            <h1>{{ __('Moderation') }}</h1>
            <p class="muted">{{ trans_choice(':count open report|:count open reports', $openCount, ['count' => $openCount]) }}</p>
        </div>
        <label class="inline">{{ __('Show') }}
            <select wire:model.live="status" data-testid="moderation-status">
                <option value="open">{{ __('Open') }}</option>
                <option value="hidden">{{ __('Hidden') }}</option>
                <option value="deleted">{{ __('Deleted') }}</option>
                <option value="dismissed">{{ __('Dismissed') }}</option>
                <option value="all">{{ __('Everything') }}</option>
            </select>
        </label>
    </header>

    @if($message)<p role="status" class="notice" data-testid="moderation-message">{{ $message }}</p>@endif

    <label>{{ __('Note (saved with the action)') }}
        <input type="text" wire:model="note" maxlength="500" data-testid="moderation-note" placeholder="{{ __('Optional') }}">
    </label>

    @forelse($reports as $r)
        @php($target = $r->target())
        <article class="card" wire:key="report-{{ $r->id }}" data-testid="report-{{ $r->id }}" style="margin-bottom:10px">
            <p>
                <strong>{{ \App\Support\Labels::label('moderation_type', $r->type) }} #{{ $r->target_id }}</strong>
                <span class="badge">{{ \App\Support\Labels::label('report', $r->status) }}</span>
                <span class="muted">&middot; {{ __('reported by') }} <bdi style="white-space:nowrap">{{ $r->reporter?->name ?? __('a deleted user') }}</bdi> &middot; <bdi style="white-space:nowrap">{{ \App\Support\Dates::format($r->created_at) }}</bdi></span>
            </p>
            <p class="muted" data-testid="report-reason">{{ $r->reason }}</p>
            <blockquote data-testid="report-content" style="border-left:3px solid var(--line,#e5e7eb);padding-left:10px;margin:6px 0">
                @if($target)
                    {{ \Illuminate\Support\Str::limit((string) $target->body, 400) }}
                    @if($target->hidden_at ?? null)<span class="muted"> &middot; {{ __('hidden') }}</span>@endif
                @else
                    <span class="muted">{{ __('The content no longer exists.') }}</span>
                @endif
            </blockquote>
            @if($r->status === 'open' && $target)
                <p>
                    <button type="button" class="btn secondary" wire:click="hide({{ $r->id }})" data-testid="report-hide-{{ $r->id }}">{{ __('Hide content') }}</button>
                    <button type="button" class="btn secondary" wire:click="delete({{ $r->id }})" data-testid="report-delete-{{ $r->id }}">{{ __('Delete content') }}</button>
                    <button type="button" class="link" wire:click="dismiss({{ $r->id }})" data-testid="report-dismiss-{{ $r->id }}">{{ __('Dismiss report') }}</button>
                </p>
            @endif
        </article>
    @empty
        <p class="muted" data-testid="moderation-empty">{{ __('No reports in this view.') }}</p>
    @endforelse
</div>
