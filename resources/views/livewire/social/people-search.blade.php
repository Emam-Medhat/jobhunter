<div data-testid="people-search">
    <h1>{{ __('Find people') }}</h1>
    <p class="muted">{{ __('Search the profiles people made public. Private profiles are never listed here.') }}</p>

    <div class="card">
        <div class="grid">
            <label>{{ __('Name') }} <input type="text" wire:model.live.debounce.400ms="name" data-testid="search-name" placeholder="{{ __('Omar') }}"></label>
            <label>{{ __('Company') }} <input type="text" wire:model.live.debounce.400ms="company" data-testid="search-company" placeholder="{{ __('Nile Robotics') }}"></label>
            <label>{{ __('Skill') }} <input type="text" wire:model.live.debounce.400ms="skill" data-testid="search-skill" placeholder="{{ __('Laravel') }}"></label>
            <label>{{ __('Location') }} <input type="text" wire:model.live.debounce.400ms="location" data-testid="search-location" placeholder="{{ __('Egypt') }}"></label>
        </div>
        <button type="button" class="link" wire:click="clear" data-testid="search-clear">{{ __('Clear') }}</button>
    </div>

    @if($people)
        <p class="muted" data-testid="result-count">{{ trans_choice(':count person found|:count people found', $people->total(), ['count' => $people->total()]) }}</p>

        @forelse($people as $p)
            <article class="card" wire:key="person-{{ $p->id }}" data-testid="person-{{ $p->id }}">
                <strong>{{ $p->full_name ?: $p->user?->name }}</strong>
                @if(filled($p->headline))<p class="muted" style="margin:.15rem 0">{{ $p->headline }}</p>@endif
                <p class="muted" style="margin:.15rem 0">
                    {{ collect([$p->current_city, $p->current_country])->filter()->implode(', ') }}
                    @if($p->experiences->isNotEmpty())
                        &middot; {{ $p->experiences->firstWhere('is_current', true)?->company ?? $p->experiences->first()->company }}
                    @endif
                </p>
                @if($p->skills->isNotEmpty())
                    <p class="pp-chips" style="display:flex;gap:.35rem;flex-wrap:wrap">@foreach($p->skills->take(6) as $s)<span class="chip">{{ $s->name }}</span>@endforeach</p>
                @endif
                @if($p->user?->profile_slug)
                    <a class="btn secondary" href="{{ route('profile.public', ['slug' => $p->user->profile_slug]) }}" data-testid="open-{{ $p->id }}">{{ __('Open profile') }}</a>
                @endif
            </article>
        @empty
            <p class="muted" data-testid="people-empty">{{ __('No public profiles match these filters. Try a shorter name, another company, or a wider location.') }}</p>
        @endforelse

        {{ $people->links() }}
    @else
        <p class="muted" data-testid="people-prompt">{{ __('Type a name, a company, a skill or a location to search.') }}</p>
    @endif
</div>
