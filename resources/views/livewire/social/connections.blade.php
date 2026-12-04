<div class="sc">
    <header class="page-head">
        <div>
            <h1>{{ __('Connections') }}</h1>
            <p class="muted">{{ __('A connection is mutual and has to be accepted. A follow is one-way and needs no answer.') }}</p>
        </div>
        <a class="btn secondary" href="{{ route('feed') }}">{{ __('Feed') }}</a>
    </header>
    @if($message)<p class="ok" role="status" data-testid="connections-message">{{ $message }}</p>@endif

    <section class="card">
        <h2>{{ __('Find people') }}</h2>
        <input type="search" wire:model.live.debounce.400ms="q" placeholder="{{ __('Search by name') }}" aria-label="{{ __('Search people') }}" data-testid="people-search">
        @if($search)
            <ul class="sc-list" data-testid="people-results">
                @foreach($search as $person)
                    <li wire:key="found-{{ $person->id }}">
                        <span><strong>{{ $person->displayName() }}</strong> <span class="muted">{{ $person->candidateProfile?->headline }}</span></span>
                        <span class="sc-actions">
                            @if(in_array($person->id, auth()->user()->connectionIds(), true))
                                <span class="badge ok">{{ __('Connected') }}</span>
                            @else
                                <button type="button" class="btn secondary" wire:click="sendRequest({{ $person->id }})" data-testid="connect-{{ $person->id }}">{{ __('Connect') }}</button>
                            @endif
                            <button type="button" class="link" wire:click="toggleFollow({{ $person->id }})" data-testid="follow-{{ $person->id }}">{{ auth()->user()->follows($person->id) ? __('Unfollow') : __('Follow') }}</button>
                        </span>
                    </li>
                @endforeach
            </ul>
        @elseif(mb_strlen(trim($q)) >= 2)
            <p class="muted">{{ __('No people match that name.') }}</p>
        @endif
    </section>

    @if($incoming->isNotEmpty())
        <section class="card" data-testid="incoming-requests">
            <h2>{{ __('Requests to you') }}</h2>
            <ul class="sc-list">
                @foreach($incoming as $c)
                    <li wire:key="in-{{ $c->id }}">
                        <span><strong>{{ $c->requester->displayName() }}</strong></span>
                        <span class="sc-actions">
                            <button type="button" class="btn" wire:click="accept({{ $c->id }})" data-testid="accept-{{ $c->id }}">{{ __('Accept') }}</button>
                            <button type="button" class="btn secondary" wire:click="decline({{ $c->id }})" data-testid="decline-{{ $c->id }}">{{ __('Decline') }}</button>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($outgoing->isNotEmpty())
        <section class="card" data-testid="outgoing-requests">
            <h2>{{ __('Sent requests') }}</h2>
            <ul class="sc-list">
                @foreach($outgoing as $c)
                    <li wire:key="out-{{ $c->id }}">
                        <span><strong>{{ $c->addressee->displayName() }}</strong> <span class="muted">{{ __('pending') }}</span></span>
                        <button type="button" class="link" wire:click="remove({{ $c->id }})">{{ __('Withdraw') }}</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card" data-testid="my-connections">
        <h2>{{ __('Your connections') }} ({{ $connections->count() }})</h2>
        @forelse($connections as $person)
            <p wire:key="conn-{{ $person->id }}">
                <strong>{{ $person->displayName() }}</strong>
                <span class="muted">{{ $person->candidateProfile?->headline }}</span>
            </p>
        @empty
            <p class="muted" data-testid="connections-empty">{{ __('No connections yet.') }}</p>
        @endforelse
    </section>

    <div class="sc-two">
        <section class="card" data-testid="following-list">
            <h2>{{ __('Following') }} ({{ $following->count() }})</h2>
            @forelse($following as $person)
                <p wire:key="fol-{{ $person->id }}">{{ $person->displayName() }}</p>
            @empty
                <p class="muted">{{ __('Not following anyone yet.') }}</p>
            @endforelse
        </section>
        <section class="card" data-testid="followers-list">
            <h2>{{ __('Followers') }} ({{ $followers->count() }})</h2>
            @forelse($followers as $person)
                <p wire:key="fwr-{{ $person->id }}">{{ $person->displayName() }}</p>
            @empty
                <p class="muted">{{ __('No followers yet.') }}</p>
            @endforelse
        </section>
    </div>
</div>
