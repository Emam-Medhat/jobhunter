<div data-testid="admin-user-detail">
    <p class="muted"><a href="{{ route('admin.users') }}">{{ __('Users') }}</a></p>
    <h1 data-testid="user-name">{{ $user->name }}</h1>
    @if(session('user-detail-message'))<p role="status" class="notice" data-testid="user-detail-message">{{ session('user-detail-message') }}</p>@endif

    <section class="card" data-testid="user-summary">
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;margin-bottom:.6rem">
            @if($user->isSuspended())
                <span class="badge warn" data-testid="user-status-suspended">{{ __('Suspended') }}</span>
            @else
                <span class="badge ok" data-testid="user-status-active">{{ __('Active') }}</span>
            @endif
            <span class="badge">{{ $user->getRoleNames()->map(fn ($r) => match ($r) { 'candidate' => __('Candidate'), 'admin' => __('Admin'), 'super_admin' => __('Super admin'), default => $r })->implode(', ') ?: __('No role') }}</span>
            @if($user->email_verified_at)<span class="badge ok">{{ __('Email verified') }}</span>@else<span class="badge">{{ __('Email not verified') }}</span>@endif
        </div>
        <p data-testid="user-email">{{ $unlocked ? $user->email : \App\Services\Admin\StaffDataAccess::maskEmail($user->email) }}</p>
        <p class="muted">
            {!! __('Joined :date', ['date' => new \Illuminate\Support\HtmlString('<bdi dir="ltr">'.e($user->created_at?->format('Y-m-d')).'</bdi>')]) !!} &middot;
            {!! __('Last login: :when', ['when' => new \Illuminate\Support\HtmlString($user->last_login_at ? '<bdi dir="ltr">'.e($user->last_login_at->format('Y-m-d H:i')).'</bdi>' : e(__('never')))]) !!}
        </p>
        @if($unlocked)
        @if($user->candidateProfile)
            <p class="muted" data-testid="user-headline">
                {{ $user->candidateProfile->headline ?: $user->candidateProfile->current_position }}
                @if($user->candidateProfile->current_city || $user->candidateProfile->current_country)
                    &middot; <bdi>{{ collect([$user->candidateProfile->current_city, $user->candidateProfile->current_country])->filter()->implode(', ') }}</bdi>
                @endif
                @if($user->candidateProfile->years_of_experience) &middot; {{ trans_choice(':count year of experience|:count years of experience', (int) $user->candidateProfile->years_of_experience, ['count' => $user->candidateProfile->years_of_experience]) }}@endif
            </p>
        @endif
        @endif
        @can('assignRoles', $user)
            <label>{{ __('Role') }}
                <select wire:change="setRole($event.target.value)" data-testid="user-role-select">
                    @foreach(['candidate','admin','super_admin'] as $r)<option value="{{ $r }}" @selected($user->hasRole($r))>{{ __($r) }}</option>@endforeach
                </select>
            </label>
        @endcan
    </section>

    <section class="card" data-testid="user-data-access" style="margin-top:16px">
        <h2>{{ __('Personal data') }}</h2>
        @if($unlocked)
            <p class="muted" data-testid="data-access-open">{{ __('You are viewing this person\'s email, profile, applications and posts. This view was written to the audit log with your name and reason.') }}</p>
            <button type="button" class="btn secondary" wire:click="lock" data-testid="lock-data">{{ __('Hide personal data') }}</button>
        @else
            <p class="muted">{{ __('Email, profile, applications and posts are hidden. To see them for support, say why. Your name, the reason and what you saw are written to the audit log. One person at a time.') }}</p>
            <label>{{ __('Why do you need to see this person\'s data?') }}
                <textarea rows="2" maxlength="500" wire:model="accessReason" data-testid="access-reason-input"></textarea>
            </label>
            <label>{{ __('Ticket reference (optional)') }}
                <input type="text" maxlength="60" wire:model="accessTicket" data-testid="access-ticket-input">
            </label>
            @error('accessTicket')<p class="err" data-testid="access-ticket-error">{{ $message }}</p>@enderror
            @error('accessReason')<p class="err" data-testid="access-reason-error">{{ $message }}</p>@enderror
            <button type="button" class="btn" wire:click="unlock" data-testid="unlock-data">{{ __('Show personal data') }}</button>
        @endif
    </section>

    <section class="card" data-testid="user-suspension" style="margin-top:16px">
        <h2>{{ __('Suspension') }}</h2>
        @if($user->isSuspended())
            <p data-testid="suspension-reason">{{ $user->suspended_reason }}</p>
            <p class="muted">
                {{ __('Suspended :when', ['when' => $user->suspended_at?->format('Y-m-d H:i')]) }}
                @if($user->suspendedBy) &middot; {{ __('by :name', ['name' => $user->suspendedBy->name]) }}@endif
            </p>
            @can('manage', $user)
                <button type="button" class="btn" wire:click="reinstate" data-testid="reinstate-user">{{ __('Reinstate this account') }}</button>
            @endcan
        @else
            <p class="muted">{{ __('This account is active. Suspending it blocks sign-in immediately and ends any session on the next request.') }}</p>
            @can('manage', $user)
                @if($user->id === auth()->id())
                    <p class="muted" data-testid="suspension-self">{{ __('You cannot suspend your own account.') }}</p>
                @elseif(! $suspending)
                    <button type="button" class="btn secondary" wire:click="startSuspend" data-testid="start-suspend">{{ __('Suspend this account') }}</button>
                @endif
            @endcan
        @endif

        @if($suspending)
            <div data-testid="suspension-form" style="margin-top:.8rem">
                <label>{{ __('Why is this account being suspended?') }}
                    <textarea rows="2" maxlength="500" wire:model="reason" data-testid="suspension-reason-input"></textarea>
                </label>
                @error('reason')<p class="err" data-testid="suspension-reason-error">{{ $message }}</p>@enderror
                <p class="muted">{{ __('The person sees this reason when they try to sign in. It is written to the audit log.') }}</p>
                <div style="display:flex;gap:.5rem">
                    <button type="button" class="btn" wire:click="suspend" data-testid="confirm-suspend">{{ __('Suspend account') }}</button>
                    <button type="button" class="btn secondary" wire:click="cancelSuspend" data-testid="cancel-suspend">{{ __('Cancel') }}</button>
                </div>
            </div>
        @endif
    </section>

    <section class="card" style="margin-top:16px" data-testid="user-applications">
        <h2>{{ __('Applications') }} <span class="muted">({{ number_format($applicationCount) }})</span></h2>
        @forelse($applications as $a)
            <p wire:key="app-{{ $a->id }}">
                <strong>{{ $a->title }}</strong>
                <span class="muted">{{ $a->company_name }} &middot; {{ \App\Support\Labels::stage($a->stage) }} &middot; {{ $a->applied_at?->format('Y-m-d') ?? __('not applied') }}</span>
            </p>
        @empty
            <p class="muted">{{ __('No applications.') }}</p>
        @endforelse
    </section>

    <section class="card" style="margin-top:16px" data-testid="user-posts">
        <h2>{{ __('Posts') }} <span class="muted">({{ number_format($postCount) }})</span></h2>
        @forelse($posts as $p)
            <p wire:key="post-{{ $p->id }}">{{ \Illuminate\Support\Str::limit($p->body, 160) }} <span class="muted">{{ $p->created_at?->format('Y-m-d') }}</span></p>
        @empty
            <p class="muted">{{ __('No posts.') }}</p>
        @endforelse
    </section>

    <section class="card" style="margin-top:16px" data-testid="user-decisions">
        <h2>{{ __('Staff actions on this account') }}</h2>
        @forelse($decisions as $d)
            <p wire:key="decision-{{ $d->id }}">
                <strong>{{ match ($d->action) { 'admin.user_suspended' => __('Suspended'), 'admin.user_reinstated' => __('Reinstated'), 'admin.role_changed' => __('Role changed'), 'admin.user_data_viewed' => __('Personal data viewed'), default => $d->action } }}</strong>
                <span class="muted"><bdi dir="ltr">{{ $d->created_at?->format('Y-m-d H:i') }}</bdi></span>
                @if($d->actor) <span class="muted">{{ __('by :name', ['name' => $d->actor->name]) }}</span>@endif
                @if(! empty($d->metadata['reason'])) &ldquo;<bdi>{{ $d->metadata['reason'] }}</bdi>&rdquo;@endif
                @if(! empty($d->metadata['ticket'])) <span class="muted" data-testid="decision-ticket">{{ __('Ticket:') }} <bdi dir="ltr">{{ $d->metadata['ticket'] }}</bdi></span>@endif
            </p>
        @empty
            <p class="muted">{{ __('No staff action yet.') }}</p>
        @endforelse
    </section>
</div>
