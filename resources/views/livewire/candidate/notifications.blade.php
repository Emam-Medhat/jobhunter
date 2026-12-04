<div>
    <h1>{{ __('Notifications') }}</h1>
    <p><button type="button" wire:click="markAllRead" data-testid="mark-all-read">{{ __('Mark all read') }}</button></p>
    <div data-testid="notification-list">
        @forelse($rows as $n)
            <article @class(['card', 'u-mb-12', 'is-unread' => ! $n->read_at])>
                @if(($n->data['kind'] ?? '') === 'matches_digest')
                    <strong>{{ __('New recommended jobs (') }}{{ $n->data['count'] ?? 0 }})</strong>
                    <ul class="u-mt-2">@foreach($n->data['matches'] ?? [] as $m)<li>{{ $m['title'] }} {{ __('at') }} {{ $m['company'] }} {{ __('(match') }} {{ $m['score'] }}%)</li>@endforeach</ul>
                @elseif(($n->data['kind'] ?? '') === 'saved_search_matches')
                    <strong data-testid="saved-search-matches">{{ trans_choice(':count job added or refreshed matches ":name"|:count jobs added or refreshed match ":name"', $n->data['count'] ?? 0, ['count' => $n->data['count'] ?? 0, 'name' => $n->data['name'] ?? '']) }}</strong>
                    <p class="u-mt-1"><a href="{{ $n->data['url'] ?? '/jobs' }}">{{ __('View matching jobs') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'company_watch_alert')
                    <strong>{{ $n->data['count'] ?? 0 }} {{ __('new jobs at companies you watch') }}</strong>
                    <ul class="u-mt-2">@foreach($n->data['jobs'] ?? [] as $j)<li>{{ $j['title'] }} {{ __('at') }} {{ $j['company'] }}</li>@endforeach</ul>
                    <p class="u-mt-1"><a href="/companies?view=watching">{{ __('See your watched companies') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'saved_search_alert')
                    <strong>{{ $n->data['count'] ?? 0 }} {{ __('new jobs match "') }}{{ $n->data['name'] ?? '' }}&quot;</strong>
                    <ul class="u-mt-2">@foreach($n->data['jobs'] ?? [] as $j)<li>{{ $j['title'] }} {{ __('at') }} {{ $j['company'] }}</li>@endforeach</ul>
                    <p class="u-mt-1"><a href="{{ $n->data['url'] ?? '/jobs' }}">{{ __('View matching jobs') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'followup_due')
                    <strong>{{ __('Follow-ups due (') }}{{ $n->data['count'] ?? 0 }})</strong>
                    <ul class="u-mt-2">@foreach($n->data['items'] ?? [] as $i)<li>{{ $i['title'] }} {{ __('at') }} {{ $i['company'] }}: {{ $i['next_action'] }} {{ __('(due') }} {{ $i['due'] }})</li>@endforeach</ul>
                    @if($n->data['stale'] ?? [])
                        <strong>{{ __('Waiting with no follow-up scheduled') }}</strong>
                        <ul class="u-mt-2">@foreach($n->data['stale'] as $i)<li>{{ $i['title'] }} {{ __('at') }} {{ $i['company'] }} ({{ $i['stage'] }}, {{ $i['days'] }} {{ __('days)') }}</li>@endforeach</ul>
                    @endif
                @elseif(($n->data['kind'] ?? '') === 'post_activity')
                    <strong>{{ $n->data['actor'] ?? __('Someone') }}</strong>
                    {{ ($n->data['action'] ?? '') === 'like' ? __('liked your post.') : __('commented on your post.') }}
                    @if($n->data['excerpt'] ?? null)<span class="muted">&ldquo;{{ $n->data['excerpt'] }}&rdquo;</span>@endif
                    <p class="u-mt-1"><a href="{{ $n->data['url'] ?? '/feed' }}">{{ __('Open the feed') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'profile_recommendation')
                    <strong>{{ $n->data['actor'] ?? __('Someone') }}</strong>
                    {{ __('wrote you a recommendation.') }}
                    @if($n->data['excerpt'] ?? null)<span class="muted">&ldquo;{{ $n->data['excerpt'] }}&rdquo;</span>@endif
                    <p class="u-mt-1"><a href="{{ $n->data['url'] ?? '/profile' }}">{{ __('Review it on your profile') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'connection_activity')
                    <strong>{{ $n->data['actor'] ?? __('Someone') }}</strong>
                    {{ ($n->data['action'] ?? '') === 'accepted' ? __('accepted your connection request.') : __('sent you a connection request.') }}
                    <p class="u-mt-1"><a href="{{ $n->data['url'] ?? '/connections' }}">{{ __('Open connections') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'verification_decided')
                    @if($n->data['approved'] ?? false)
                        <strong data-testid="verification-decided-approved">{{ __('Your verification request for :company was approved. The verified badge now shows on your company page.', ['company' => $n->data['company'] ?? '']) }}</strong>
                    @else
                        <strong data-testid="verification-decided-rejected">{{ __('Your verification request for :company was not approved. You can ask again from your company profile.', ['company' => $n->data['company'] ?? '']) }}</strong>
                    @endif
                    @if($n->data['note'] ?? null)<p class="u-mt-1 muted">{{ __('Note from the reviewer: :note', ['note' => $n->data['note']]) }}</p>@endif
                    <p class="u-mt-1"><a href="{{ $n->data['url'] ?? '/employer/company' }}">{{ __('Open company profile') }}</a></p>
                @elseif(($n->data['kind'] ?? '') === 'staff_data_viewed')
                    <strong data-testid="staff-viewed-note">{{ __('Our staff looked at your account data') }}</strong>
                    <p class="u-mt-1">{{ __('Sections viewed: :sections', ['sections' => (new \App\Notifications\StaffViewedYourData($n->data['sections'] ?? [], ''))->sectionNames()]) }}</p>
                    <p class="u-mt-1">{{ __('Reason given: :reason', ['reason' => $n->data['reason'] ?? '']) }}</p>
                @else
                    <strong>{{ __('Notification') }}</strong>
                @endif
                <p class="muted u-mt-1">{{ \App\Support\Dates::format($n->created_at) }}@if($n->read_at) {{ __('· read') }} @else {{ __('· unread') }} @endif</p>
            </article>
        @empty
            <p class="muted">{{ __('No notifications yet.') }}</p>
        @endforelse
    </div>
    {{ $rows->links() }}
</div>
