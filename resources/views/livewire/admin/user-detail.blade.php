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
        <p data-testid="user-email">{{ $user->email }}</p>
        <p class="muted">
            {{ __('Joined :date', ['date' => $user->created_at?->format('Y-m-d')]) }} &middot;
            {{ __('Last login: :when', ['when' => $user->last_login_at?->format('Y-m-d H:i') ?? __('never')]) }}
        </p>
        @if($user->candidateProfile)
            <p class="muted" data-testid="user-headline">
                {{ $user->candidateProfile->headline ?: $user->candidateProfile->current_position }}
                @if($user->candidateProfile->current_city || $user->candidateProfile->current_country)
                    &middot; {{ collect([$user->candidateProfile->current_city, $user->candidateProfile->current_country])->filter()->implode(', ') }}
                @endif
                @if($user->candidateProfile->years_of_experience) &middot; {{ trans_choice(':count year of experience|:count years of experience', (int) $user->candidateProfile->years_of_experience, ['count' => $user->candidateProfile->years_of_experience]) }}@endif
            </p>
        @endif
        @can('assignRoles', $user)
            <label>{{ __('Role') }}
                <select wire:change="setRole($event.target.value)" data-testid="user-role-select">
                    @foreach(['candidate','admin','super_admin'] as $r)<option value="{{ $r }}" @selected($user->hasRole($r))>{{ __($r) }}</option>@endforeach
                </select>
            </label>
        @endcan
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
                <span class="muted">{{ $a->company_name }} &middot; {{ $a->stage }} &middot; {{ $a->applied_at?->format('Y-m-d') ?? __('not applied') }}</span>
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
                <strong>{{ match ($d->action) { 'admin.user_suspended' => __('Suspended'), 'admin.user_reinstated' => __('Reinstated'), 'admin.role_changed' => __('Role changed'), default => $d->action } }}</strong>
                <span class="muted">{{ $d->created_at?->format('Y-m-d H:i') }}</span>
                @if(! empty($d->metadata['reason'])) &ldquo;{{ $d->metadata['reason'] }}&rdquo;@endif
            </p>
        @empty
            <p class="muted">{{ __('No staff action yet.') }}</p>
        @endforelse
    </section>
</div>
