<div>
    <h1>My CVs</h1>
    <p class="muted">PDF or DOCX, up to 5 MB. Your files are private to your account. You can delete them permanently at any time.</p>
    @if($message)<p class="ok" data-testid="cv-message">{{ $message }}</p>@endif
    <form wire:submit="saveCv" class="stack">
        <label>CV file <input type="file" wire:model="file" accept=".pdf,.docx" aria-label="CV file"></label>
        <label>Label (optional) <input type="text" wire:model="label" maxlength="120" aria-label="CV label"></label>
        @error('file')<p class="error" data-testid="cv-error">{{ $message }}</p>@enderror
        @error('label')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" wire:loading.attr="disabled">Upload CV</button>
    </form>
    <h2>Your files</h2>
    @forelse($cvs as $cv)
        <article data-cv="{{ $cv->id }}">
            <strong>Version {{ $cv->version }}</strong>@if($cv->label) &middot; {{ $cv->label }}@endif
            @if($cv->is_default)<span class="badge">Default</span>@endif
            <div class="muted">{{ $cv->original_name }} &middot; {{ number_format($cv->size_bytes / 1024, 0) }} KB &middot; {{ $cv->created_at->format('Y-m-d H:i') }}</div>
            <div class="muted" data-testid="cv-status-{{ $cv->id }}">@if($cv->extraction_status==='ok')Text read. <a href="{{ route('cvs.review', $cv) }}">Review &amp; correct</a>@elseif($cv->extraction_status==='failed')Could not read: {{ $cv->extraction_error }}@else Processing...@endif</div>
            <div class="actions">
                <a href="{{ route('cvs.download', $cv) }}">Download</a>
                @unless($cv->is_default)<button type="button" wire:click="makeDefault({{ $cv->id }})">Make default</button>@endunless
                <button type="button" wire:click="delete({{ $cv->id }})" wire:confirm="Permanently delete this CV file and everything extracted from it?">Delete permanently</button>
            </div>
        </article>
    @empty
        <p>No CV uploaded yet.</p>
    @endforelse
</div>
