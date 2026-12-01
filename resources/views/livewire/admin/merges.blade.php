<div>
    <h1>Merged jobs</h1>
    <p class="muted">Jobs that several sources list. Separating moves one source record to its own job and keeps its external ID, links, attribution and the merge history.</p>
    @if($message)<p role="status" class="notice">{{ $message }}</p>@endif
    @forelse($jobs as $job)
        <div class="card" wire:key="m-{{ $job->id }}"><strong>{{ $job->title }}</strong> at {{ $job->company_name }}
            <ul>@foreach($job->records as $r)
                <li wire:key="r-{{ $r->id }}">{{ $r->source->name }} #{{ $r->external_id }} <a href="{{ $r->original_url }}" rel="noopener noreferrer nofollow" target="_blank">original</a>
                    <button type="button" wire:click="separate({{ $r->id }})">Separate</button></li>
            @endforeach</ul></div>
    @empty
        <p class="muted">No merged jobs.</p>
    @endforelse
</div>
