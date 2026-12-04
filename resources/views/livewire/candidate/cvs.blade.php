<div>
    <h1>{{ __('My CVs') }}</h1>
    <p class="muted">{{ __('PDF or DOCX, up to 5 MB. Your files are private to your account. You can delete them permanently at any time.') }}</p>
    @if($message)<p class="ok" data-testid="cv-message">{{ $message }}</p>@endif
    <form wire:submit="saveCv" class="stack">
        <label>{{ __('CV file') }} <input type="file" wire:model="file" accept=".pdf,.docx" aria-label="{{ __('CV file') }}"></label>
        <label>{{ __('Label (optional)') }} <input type="text" wire:model="label" maxlength="120" aria-label="{{ __('CV label') }}"></label>
        @error('file')<p class="error" data-testid="cv-error">{{ $message }}</p>@enderror
        @error('label')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" wire:loading.attr="disabled">{{ __('Upload CV') }}</button>
    </form>
    <h2>{{ __('Your files') }}</h2>
    @forelse($cvs as $cv)
        <article data-cv="{{ $cv->id }}">
            <strong>{{ __('Version') }} {{ $cv->version }}</strong>@if($cv->label) &middot; {{ $cv->label }}@endif
            @if($cv->is_default)<span class="badge">{{ __('Default') }}</span>@endif
            <div class="muted">{{ $cv->original_name }} &middot; {{ number_format($cv->size_bytes / 1024, 0) }} {{ __('KB ·') }} <bdi>{{ \App\Support\Dates::format($cv->created_at) }}</bdi></div>
            <div class="muted" data-testid="cv-status-{{ $cv->id }}">@if($cv->extraction_status==='ok'){{ __('Text read.') }} <a href="{{ route('cvs.review', $cv) }}">{{ __('Review & correct') }}</a>@elseif($cv->extraction_status==='failed'){{ __('Could not read:') }} {{ $cv->extraction_error }}@elseif(\App\Support\Waiting::stalled($cv->updated_at ?? $cv->created_at)){{ __('Processing...') }}</div><p class="notice" role="status" data-testid="cv-stalled-{{ $cv->id }}">{{ __('This is taking longer than expected. The background worker may be busy or stopped. Nothing is lost.') }} <button type="button" class="btn secondary" wire:click="$refresh">{{ __('Refresh') }}</button></p><div class="muted">@else {{ __('Processing...') }}@endif</div>
            <div class="actions">
                <a href="{{ $cv->downloadUrl() }}">{{ __('Download') }}</a>
                @unless($cv->is_default)<button type="button" wire:click="makeDefault({{ $cv->id }})">{{ __('Make default') }}</button>@endunless
                <button type="button" wire:click="delete({{ $cv->id }})" wire:confirm="Permanently delete this CV file and everything extracted from it?">{{ __('Delete permanently') }}</button>
            </div>
        </article>
    @empty
        <p>{{ __('No CV uploaded yet.') }}</p>
    @endforelse
</div>
