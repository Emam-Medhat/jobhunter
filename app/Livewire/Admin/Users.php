<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Users extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public function updatingSearch() { $this->resetPage(); }

    public function setRole(int $userId, string $role)
    {
        $target = User::findOrFail($userId);
        $this->authorize('assignRoles', $target);
        abort_unless(in_array($role, [User::ROLE_CANDIDATE, User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true), 422);

        $old = $target->getRoleNames()->all();
        $target->syncRoles([$role]);
        AuditLogger::log('admin.role_changed', $target, ['from' => $old, 'to' => $role]);
    }

    public function toggleSuspend(int $userId)
    {
        $target = User::findOrFail($userId);
        $this->authorize('manage', $target);
        abort_if($target->id === auth()->id(), 403);

        $target->forceFill(['status' => $target->status === 'active' ? 'suspended' : 'active'])->save();
        AuditLogger::log('admin.user_status_changed', $target, ['status' => $target->status]);
    }

    public function render()
    {
        $this->authorize('viewAny', User::class);
        $users = User::query()->with('roles:id,name')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('email', 'like', '%'.addcslashes($this->search, '%_\\').'%')
                ->orWhere('name', 'like', '%'.addcslashes($this->search, '%_\\').'%')))
            ->orderByDesc('id')->paginate(20);

        return view('livewire.admin.users', ['users' => $users]);
    }
}
