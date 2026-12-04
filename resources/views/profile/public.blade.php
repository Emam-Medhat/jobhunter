<x-layouts.public :title="$displayName.' - '.__('Profile')" :description="$headline ?: __('Public profile')">
    @if($isOwner)
        <div class="pp-owner">
            <span>{{ __('This is how your public profile looks to anyone with the link.') }}</span>
            <a href="{{ route('profile') }}" class="btn secondary">{{ __('Edit profile') }}</a>
        </div>
    @endif

    <article class="pp-card">
        <div class="pp-cover" @if($coverUrl) style="background-image:url('{{ $coverUrl }}')" @endif aria-hidden="true"></div>
        <div class="pp-head">
            @if($avatarUrl)
                <img class="pp-avatar" src="{{ $avatarUrl }}" alt="{{ $displayName }}" width="112" height="112">
            @else
                <span class="pp-avatar pp-avatar-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($displayName, 0, 1)) }}</span>
            @endif
            <div class="pp-identity">
                <h1>{{ $displayName }}</h1>
                @if($headline)<p class="pp-headline">{{ $headline }}</p>@endif
                <p class="pp-meta">
                    @if($location)<span>{{ $location }}</span>@endif
                    @if($memberSince)<span>{{ __('Member since') }} {{ $memberSince->format('F Y') }}</span>@endif
                </p>
                @if($links->isNotEmpty())
                    <p class="pp-links">
                        @foreach($links as $label => $url)
                            <a class="chip" href="{{ $url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $label }}</a>
                        @endforeach
                    </p>
                @endif
            </div>
        </div>

        @if(filled($about))
            <section class="pp-section">
                <h2>{{ __('About') }}</h2>
                <p class="pp-text">{!! nl2br(e($about)) !!}</p>
            </section>
        @endif

        @if($experiences->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Experience') }}</h2>
                <ul class="pp-timeline">
                    @foreach($experiences as $e)
                        <li>
                            <strong>{{ $e->title }}</strong>
                            <span class="pp-sub">{{ $e->company }}@if($e->location) - {{ $e->location }}@endif</span>
                            <span class="pp-when">{{ $e->start_date?->format('M Y') }}@if($e->start_date) - @endif{{ $e->is_current ? __('Present') : ($e->end_date?->format('M Y') ?? '') }}</span>
                            @if(filled($e->description))<p class="pp-text">{!! nl2br(e($e->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($educations->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Education') }}</h2>
                <ul class="pp-timeline">
                    @foreach($educations as $e)
                        <li>
                            <strong>{{ $e->institution }}</strong>
                            <span class="pp-sub">{{ collect([$e->degree, $e->field_of_study])->filter()->implode(', ') }}</span>
                            <span class="pp-when">{{ collect([$e->start_year, $e->end_year])->filter()->implode(' - ') }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($projects->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Projects') }}</h2>
                <ul class="pp-timeline">
                    @foreach($projects as $p)
                        <li>
                            <strong>{{ $p->name }}</strong>
                            @php($projectUrl = \App\Http\Controllers\PublicProfileController::safeUrl($p->url))
                            @if($projectUrl)
                                <a class="pp-sub" href="{{ $projectUrl }}" target="_blank" rel="noopener noreferrer nofollow">{{ $projectUrl }}</a>
                            @endif
                            @if(filled($p->description))<p class="pp-text">{!! nl2br(e($p->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($certifications->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Certifications') }}</h2>
                <ul class="pp-timeline">
                    @foreach($certifications as $c)
                        <li>
                            <strong>{{ $c->name }}</strong>
                            <span class="pp-sub">{{ $c->issuer }}</span>
                            <span class="pp-when">{{ $c->issued_on?->format('M Y') }}</span>
                            @php($certUrl = \App\Http\Controllers\PublicProfileController::safeUrl($c->credential_url))
                            @if($certUrl)
                                <a class="pp-sub" href="{{ $certUrl }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Show credential') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($publications->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Publications') }}</h2>
                <ul class="pp-timeline">
                    @foreach($publications as $pub)
                        <li>
                            <strong>{{ $pub->title }}</strong>
                            <span class="pp-sub">{{ $pub->publisher }}</span>
                            <span class="pp-when">{{ $pub->published_on?->format('M Y') }}</span>
                            @php($pubUrl = \App\Http\Controllers\PublicProfileController::safeUrl($pub->url))
                            @if($pubUrl)
                                <a class="pp-sub" href="{{ $pubUrl }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Read it') }}</a>
                            @endif
                            @if(filled($pub->description))<p class="pp-text">{!! nl2br(e($pub->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($awards->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Awards') }}</h2>
                <ul class="pp-timeline">
                    @foreach($awards as $aw)
                        <li>
                            <strong>{{ $aw->title }}</strong>
                            <span class="pp-sub">{{ $aw->issuer }}</span>
                            <span class="pp-when">{{ $aw->awarded_on?->format('M Y') }}</span>
                            @if(filled($aw->description))<p class="pp-text">{!! nl2br(e($aw->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($volunteer->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Volunteer experience') }}</h2>
                <ul class="pp-timeline">
                    @foreach($volunteer as $v)
                        <li>
                            <strong>{{ $v->role ?: __('Volunteer') }}</strong>
                            <span class="pp-sub">{{ $v->organisation }}</span>
                            <span class="pp-when">{{ $v->started_on?->format('M Y') }}@if($v->started_on) - @endif{{ $v->ended_on?->format('M Y') ?? ($v->started_on ? __('Present') : '') }}</span>
                            @if(filled($v->description))<p class="pp-text">{!! nl2br(e($v->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($skills->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Skills') }}</h2>
                <ul class="pp-endorse" data-testid="skill-endorsements">
                    @foreach($skills as $s)
                        <li wire:key="skill-{{ $s['id'] }}">
                            <span class="chip">{{ $s['name'] }}</span>
                            <span class="muted" data-testid="endorse-count-{{ $s['id'] }}">
                                {{ trans_choice(':count endorsement|:count endorsements', $s['count'], ['count' => $s['count']]) }}
                            </span>
                            @if($canInteract && ! $s['endorsed'])
                                <form method="POST" action="{{ route('profile.endorse', ['slug' => $user->profile_slug, 'skill' => $s['id']]) }}">
                                    @csrf
                                    <button type="submit" class="link" data-testid="endorse-{{ $s['id'] }}">{{ __('Endorse') }}</button>
                                </form>
                            @elseif($canInteract && $s['endorsed'])
                                <span class="ok" data-testid="endorsed-{{ $s['id'] }}">{{ __('Endorsed') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($recommendations->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Recommendations') }}</h2>
                @foreach($recommendations as $rec)
                    <blockquote class="pp-quote" data-testid="recommendation-{{ $rec->id }}">
                        <p>{!! nl2br(e($rec->body)) !!}</p>
                        <footer>
                            <strong>{{ $rec->author?->name ?? __('Former colleague') }}</strong>
                            @if(filled($rec->relationship))<span class="pp-sub">{{ $rec->relationship }}</span>@endif
                        </footer>
                    </blockquote>
                @endforeach
            </section>
        @endif

        @if($canInteract)
            <section class="pp-section" id="block">
                @if($blockedByMe)
                    <form method="POST" action="{{ route('profile.unblock', ['slug' => $user->profile_slug]) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="link" data-testid="unblock-profile">{{ __('Unblock this person') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('profile.block', ['slug' => $user->profile_slug]) }}">
                        @csrf
                        <button type="submit" class="link" data-testid="block-profile">{{ __('Block this person') }}</button>
                    </form>
                    <p class="muted">{{ __('Blocking works both ways: neither of you can message the other, and neither of you sees the other\'s posts.') }}</p>
                @endif
            </section>
        @endif

        @if($canInteract)
            <section class="pp-section" id="recommend">
                <h2>{{ __('Write a recommendation') }}</h2>
                <p class="muted">{{ __('It goes to the owner first. Nothing is shown until they accept it.') }}</p>
                @if(session('ok'))<p class="ok">{{ session('ok') }}</p>@endif
                @if(session('error'))<p class="err">{{ session('error') }}</p>@endif
                <form method="POST" action="{{ route('profile.recommend', ['slug' => $user->profile_slug]) }}" class="stack" data-testid="recommend-form">
                    @csrf
                    <label>{{ __('How do you know them?') }}
                        <input type="text" name="relationship" maxlength="100" value="{{ old('relationship') }}" placeholder="{{ __('Worked together at ...') }}">
                    </label>
                    <label>{{ __('Your recommendation') }}
                        <textarea name="body" rows="5" maxlength="2000" required minlength="20">{{ old('body') }}</textarea>
                    </label>
                    @error('body')<p class="err">{{ $message }}</p>@enderror
                    <button type="submit" class="btn">{{ __('Send recommendation') }}</button>
                </form>
            </section>
        @endif

        @if($languages->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Languages') }}</h2>
                <p class="pp-chips">@foreach($languages as $l)<span class="chip">{{ $l['name'] }}@if($l['level']) - {{ \App\Support\Labels::label('english_level', $l['level']) }}@endif</span>@endforeach</p>
            </section>
        @endif

        @if($experiences->isEmpty() && $educations->isEmpty() && $projects->isEmpty() && $certifications->isEmpty()
            && $publications->isEmpty() && $awards->isEmpty() && $volunteer->isEmpty() && $skills->isEmpty()
            && $recommendations->isEmpty() && ! filled($about))
            <p class="muted">{{ __('This profile has no sections filled in yet.') }}</p>
        @endif
    </article>
</x-layouts.public>
