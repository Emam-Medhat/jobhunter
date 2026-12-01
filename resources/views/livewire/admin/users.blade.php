<div>
    <h1>Users</h1>
    <input type="search" placeholder="Search name or email" wire:model.live.debounce.400ms="search">
    <table class="table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody>
    @foreach($users as $u)
        <tr wire:key="u-{{ $u->id }}">
            <td>{{ $u->name }}</td><td>{{ $u->email }}</td>
            <td>@can('assignRoles', $u)
                <select wire:change="setRole({{ $u->id }}, $event.target.value)">
                    @foreach(['candidate','admin','super_admin'] as $r)<option value="{{ $r }}" @selected($u->hasRole($r))>{{ $r }}</option>@endforeach
                </select>@else {{ $u->getRoleNames()->implode(', ') }} @endcan</td>
            <td>{{ $u->status }}</td>
            <td>@can('manage', $u)@if($u->id !== auth()->id())<button class="link" wire:click="toggleSuspend({{ $u->id }})">{{ $u->status === 'active' ? 'Suspend' : 'Reactivate' }}</button>@endif @endcan</td>
        </tr>
    @endforeach
    </tbody></table>
    {{ $users->links() }}
</div>
