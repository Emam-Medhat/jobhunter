<div>
    <h1>Jobs</h1>
    <p class="muted">Jobs come from public sources. Each listing links to the original posting. Applying always happens on the source site and only when you choose to.</p>
    <input type="search" wire:model.live.debounce.400ms="q" placeholder="Search title or company" aria-label="Search jobs">
    @forelse($jobs as $job)
        <article class="card" wire:key="job-{{ $job->id }}">
            <h3>{{ $job->title }}</h3>
            <p>{{ $job->company_name }}@if($job->location) &middot; {{ $job->location }}@endif</p>
            <p class="muted">
                @foreach($job->records as $r)
                    <span class="attribution">{{ $r->source->attribution_text ?: 'Source: '.$r->source->name }}
                        &mdash; <a href="{{ $r->original_url }}" target="_blank" rel="noopener noreferrer nofollow">View original posting</a></span>@if(! $loop->last)<br>@endif
                @endforeach
            </p>
        </article>
    @empty
        <p class="muted">No active jobs match.</p>
    @endforelse
    {{ $jobs->links() }}
</div>
