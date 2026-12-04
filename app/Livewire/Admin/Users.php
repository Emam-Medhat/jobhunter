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

    #[Url]
    public string $status = '';

    #[Url]
    public string $role = '';

    /** The user whose suspension form is open, if any. */
    public ?int $suspendingId = null;

    public string $reason = '';

    public function updatingSearch() { $this->resetPage(); }
    public function updatingStatus() { $this->resetPage(); }
    public function updatingRole() { $this->resetPage(); }

    public function setRole(int $userId, string $role)
    {
        $target = User::findOrFail($userId);
        $this->authorize('assignRoles', $target);
        abort_unless(in_array($role, [User::ROLE_CANDIDATE, User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true), 422);

        $old = $target->getRoleNames()->all();
        $target->syncRoles([$role]);
        AuditLogger::log('admin.role_changed', $target, ['from' => $old, 'to' => $role]);
    }

    public function startSuspend(int $userId): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('manage', $target);
        abort_if($target->id === auth()->id(), 403);

        $this->suspendingId = $target->id;
        $this->reason = '';
        $this->resetValidation();
    }

    public function cancelSuspend(): void
    {
        $this->suspendingId = null;
        $this->reason = '';
        $this->resetValidation();
    }

    public function suspend(): void
    {
        $this->validate(['reason' => 'required|string|min:5|max:500'], [
            'reason.required' => __('Write why this account is being suspended.'),
            'reason.min' => __('The reason needs at least 5 characters.'),
        ]);

        $target = User::findOrFail($this->suspendingId);
        $this->authorize('manage', $target);
        abort_if($target->id === auth()->id(), 403);

        $target->suspend(auth()->user(), $this->reason);

        $this->suspendingId = null;
        $this->reason = '';
        session()->flash('admin-users-message', __(':name is suspended.', ['name' => $target->name]));
    }

    public function reinstate(int $userId): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('manage', $target);

        $target->reinstate(auth()->user());

        session()->flash('admin-users-message', __(':name can sign in again.', ['name' => $target->name]));
    }

    public function render()
    {
        $this->authorize('viewAny', User::class);

        $search = $this->search;
        $users = User::query()->with('roles:id,name')->withCount('applications')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('email', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($this->status === 'suspended', fn ($q) => $q->where('status', '!=', 'active'))
            ->when($this->status === 'active', fn ($q) => $q->where('status', 'active'))
            ->when(in_array($this->role, [User::ROLE_CANDIDATE, User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true),
                fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $this->role)))
            ->orderByDesc('id')->paginate(20);

        // Every number here is a real count from the users table, never an estimate.
        $counts = [
            'total' => User::count(),
            'candidates' => User::role(User::ROLE_CANDIDATE)->count(),
            'staff' => User::whereHas('roles', fn ($q) => $q->whereIn('name', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN]))->count(),
            'suspended' => User::where('status', '!=', 'active')->count(),
        ];

        return view('livewire.admin.users', ['users' => $users, 'counts' => $counts]);
    }
}
