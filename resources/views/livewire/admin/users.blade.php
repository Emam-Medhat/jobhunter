<div data-testid="admin-users">
    <h1>{{ __('Users') }}</h1>
    @if(session('admin-users-message'))<p role="status" class="notice" data-testid="admin-users-message">{{ session('admin-users-message') }}</p>@endif

    <div class="dash-stats" data-testid="user-counts">
        <div class="dash-stat"><span class="muted">{{ __('All accounts') }}</span><strong data-testid="count-total">{{ number_format($counts['total']) }}</strong></div>
        <div class="dash-stat"><span class="muted">{{ __('Candidates') }}</span><strong data-testid="count-candidates">{{ number_format($counts['candidates']) }}</strong></div>
        <div class="dash-stat"><span class="muted">{{ __('Staff') }}</span><strong data-testid="count-staff">{{ number_format($counts['staff']) }}</strong></div>
        <div class="dash-stat"><span class="muted">{{ __('Suspended') }}</span><strong data-testid="count-suspended">{{ number_format($counts['suspended']) }}</strong></div>
    </div>

    <div class="filter-row" style="display:flex;gap:.5rem;flex-wrap:wrap;margin:1rem 0">
        <input type="search" style="flex:1 1 260px;width:auto" placeholder="{{ __('Search name or email') }}" wire:model.live.debounce.400ms="search" data-testid="users-search">
        <select wire:model.live="status" style="flex:0 0 auto;width:auto;min-width:170px" data-testid="users-status-filter" aria-label="{{ __('Filter by status') }}">
            <option value="">{{ __('Any status') }}</option>
            <option value="active">{{ __('Active') }}</option>
            <option value="suspended">{{ __('Suspended') }}</option>
        </select>
        <select wire:model.live="role" style="flex:0 0 auto;width:auto;min-width:170px" data-testid="users-role-filter" aria-label="{{ __('Filter by role') }}">
            <option value="">{{ __('Any role') }}</option>
            <option value="candidate">{{ __('Candidate') }}</option>
            <option value="admin">{{ __('Admin') }}</option>
            <option value="super_admin">{{ __('Super admin') }}</option>
        </select>
    </div>

    @if($users->isEmpty())
        <p class="muted" data-testid="users-empty">{{ __('No accounts match this search.') }}</p>
    @else
        <table class="table" data-testid="users-table">
            <thead><tr>
                <th>{{ __('Name') }}</th><th>{{ __('Email') }}</th><th>{{ __('Role') }}</th><th>{{ __('Status') }}</th>
                <th>{{ __('Applications') }}</th><th>{{ __('Last login') }}</th><th></th>
            </tr></thead>
            <tbody>
            @foreach($users as $u)
                <tr wire:key="u-{{ $u->id }}" data-testid="user-row-{{ $u->id }}">
                    <td><a href="{{ route('admin.user', $u) }}" data-testid="user-link-{{ $u->id }}">{{ $u->name }}</a></td>
                    <td data-testid="user-email-{{ $u->id }}"><bdi dir="ltr">{{ \App\Services\Admin\StaffDataAccess::maskEmail($u->email) }}</bdi></td>
                    <td>@can('assignRoles', $u)
                        <select wire:change="setRole({{ $u->id }}, $event.target.value)" aria-label="{{ __('Role for :name', ['name' => $u->name]) }}">
                            @foreach(['candidate','admin','super_admin'] as $r)<option value="{{ $r }}" @selected($u->hasRole($r))>{{ __($r) }}</option>@endforeach
                        </select>@else {{ $u->getRoleNames()->map(fn ($r) => __($r))->implode(', ') }} @endcan</td>
                    <td>
                        @if($u->isSuspended())
                            <span class="badge warn" data-testid="status-suspended-{{ $u->id }}">{{ __('Suspended') }}</span>
                        @else
                            <span class="badge ok" data-testid="status-active-{{ $u->id }}">{{ __('Active') }}</span>
                        @endif
                    </td>
                    <td>{{ number_format($u->applications_count) }}</td>
                    <td class="muted">{{ $u->last_login_at?->format('Y-m-d H:i') ?? __('Never') }}</td>
                    <td>
                        @can('manage', $u)
                            @if($u->id === auth()->id())
                                <span class="muted">{{ __('You') }}</span>
                            @elseif($u->isSuspended())
                                <button type="button" class="link" wire:click="reinstate({{ $u->id }})" data-testid="reinstate-{{ $u->id }}">{{ __('Reinstate') }}</button>
                            @else
                                <button type="button" class="link" wire:click="startSuspend({{ $u->id }})" data-testid="suspend-{{ $u->id }}">{{ __('Suspend') }}</button>
                            @endif
                        @endcan
                    </td>
                </tr>
                @if($suspendingId === $u->id)
                    <tr wire:key="suspend-form-{{ $u->id }}"><td colspan="7" data-testid="suspend-form-{{ $u->id }}">
                        <label>{{ __('Why is this account being suspended?') }}
                            <textarea rows="2" maxlength="500" wire:model="reason" data-testid="suspend-reason"></textarea>
                        </label>
                        @error('reason')<p class="err" data-testid="suspend-reason-error">{{ $message }}</p>@enderror
                        <p class="muted">{{ __('The person sees this reason when they try to sign in. It is written to the audit log.') }}</p>
                        <div style="display:flex;gap:.5rem">
                            <button type="button" class="btn" wire:click="suspend" data-testid="suspend-confirm">{{ __('Suspend account') }}</button>
                            <button type="button" class="btn secondary" wire:click="cancelSuspend" data-testid="suspend-cancel">{{ __('Cancel') }}</button>
                        </div>
                    </td></tr>
                @endif
            @endforeach
            </tbody>
        </table>
        {{ $users->links() }}
    @endif
</div>
