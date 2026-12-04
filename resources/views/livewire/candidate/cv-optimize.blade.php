<div>
    <p><a href="{{ route('cvs.review', $cv) }}">{{ __('&larr; CV version') }} {{ $cv->version }}</a></p>
    <h1>{{ __('Tailor your CV') }} @if($job){{ __('for') }} {{ $job->title }}@endif</h1>
    <p class="notice">{{ __('The AI may only reword your summary and experience descriptions, using facts already in your CV. It cannot add employers, titles, dates, certificates or numbers. Your original CV is never changed. Review every change below, then create a new version.') }}</p>
    @error('optimize')<p class="error" data-testid="optimize-error">{{ $message }}</p>@enderror
    @if($resultId)<p class="ok" data-testid="optimize-created">{{ __('New CV version created.') }} <a href="{{ route('cvs') }}">{{ __('See My CVs') }}</a>.</p>@endif
    <p><button type="button" wire:click="start" wire:loading.attr="disabled" data-testid="optimize-start">{{ __('Suggest improvements') }}</button></p>
    @foreach($items as $o)
        <article data-optimization="{{ $o->id }}" data-status="{{ $o->status }}" @if(in_array($o->status, ['queued','running']) && ! \App\Support\Waiting::stalled($o->updated_at ?? $o->created_at)) wire:poll.5s @endif>
            <strong>{{ __('Suggestion #') }}{{ $o->id }}</strong> &middot; <span data-testid="optimize-status">{{ \App\Support\Labels::label('ai_status', $o->status) }}</span> @if($o->job)&middot; {{ $o->job->title }}@endif
            @if(in_array($o->status, ['queued','running']) && \App\Support\Waiting::stalled($o->updated_at ?? $o->created_at))<p class="notice" role="status" data-testid="optimize-stalled">{ __('This is taking longer than expected. The background worker may be busy or stopped. Nothing is lost.') } <button type="button" class="btn secondary" wire:click="$refresh">{ __('Refresh') }</button></p>@endif
            @if($o->error)<p class="muted" data-testid="optimize-note">{{ $o->error }}</p>@endif
            @if($o->status === 'ready')
                @forelse($o->changes ?? [] as $c)
                    <div class="change" data-change="{{ $c['id'] }}">
                        <label><input type="checkbox" value="{{ $c['id'] }}" wire:model="accept" aria-label="Accept change {{ $c['id'] }}"> <strong>{{ $c['field'] === 'summary' ? 'Professional summary' : 'Experience #'.($c['index'] + 1) }}</strong></label>
                        <p class="muted">{{ __('Before:') }}</p><p>{{ $c['before'] ?: '(empty)' }}</p>
                        <p class="muted">{{ __('After:') }}</p><p>{{ $c['after'] }}</p>
                        @foreach($c['warnings'] as $w)<p class="notice">{{ $w }}{{ __('. Check that it is true before accepting.') }}</p>@endforeach
                    </div>
                @empty
                    <p>{{ __('No safe wording changes were suggested.') }}</p>
                @endforelse
                @if(!empty($o->suggested_keywords))
                    <p><strong>{{ __('Keywords from the job that your CV does not show.') }}</strong> {{ __('Tick only the ones you really have. They are added to your skills list only if you tick them.') }}</p>
                    @foreach($o->suggested_keywords as $k)<label class="inline"><input type="checkbox" value="{{ $k }}" wire:model="keywords"> {{ $k }}</label> @endforeach
                @endif
                <p><button type="button" wire:click="approve({{ $o->id }})" data-testid="optimize-approve">{{ __('Create new CV version from ticked changes') }}</button>
                   <button type="button" wire:click="reject({{ $o->id }})">{{ __('Discard') }}</button></p>
            @endif
        </article>
    @endforeach
</div>
