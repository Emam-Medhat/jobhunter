<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class UserDetail extends Component
{
    public User $user;

    public bool $suspending = false;

    public string $reason = '';

    public function mount(User $user): void
    {
        $this->authorize('viewAny', User::class);
        $this->user = $user->load(['roles', 'candidateProfile', 'profile', 'suspendedBy']);
    }

    public function startSuspend(): void
    {
        $this->authorize('manage', $this->user);
        abort_if($this->user->id === auth()->id(), 403);
        abort_if($this->user->isSuspended(), 403);

        $this->suspending = true;
        $this->reason = '';
        $this->resetValidation();
    }

    public function cancelSuspend(): void
    {
        $this->suspending = false;
        $this->reason = '';
        $this->resetValidation();
    }

    public function suspend(): void
    {
        $this->authorize('manage', $this->user);
        abort_if($this->user->id === auth()->id(), 403);

        $this->validate(['reason' => 'required|string|min:5|max:500'], [
            'reason.required' => __('Write why this account is being suspended.'),
            'reason.min' => __('The reason needs at least 5 characters.'),
        ]);

        $this->user->suspend(auth()->user(), $this->reason);
        $this->user->refresh()->load('suspendedBy');
        $this->suspending = false;
        $this->reason = '';
        session()->flash('user-detail-message', __('This account is suspended and cannot sign in.'));
    }

    public function reinstate(): void
    {
        $this->authorize('manage', $this->user);

        $this->user->reinstate(auth()->user());
        $this->user->refresh();
        session()->flash('user-detail-message', __('This account can sign in again.'));
    }

    public function setRole(string $role): void
    {
        $this->authorize('assignRoles', $this->user);
        abort_unless(in_array($role, [User::ROLE_CANDIDATE, User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true), 422);

        $old = $this->user->getRoleNames()->all();
        $this->user->syncRoles([$role]);
        $this->user->refresh()->load('roles');
        AuditLogger::log('admin.role_changed', $this->user, ['from' => $old, 'to' => $role]);
    }

    public function render()
    {
        $this->authorize('viewAny', User::class);

        return view('livewire.admin.user-detail', [
            'applications' => $this->user->applications()->with('job:id,title')->limit(5)->get(),
            'applicationCount' => $this->user->applications()->count(),
            'posts' => $this->user->posts()->limit(5)->get(),
            'postCount' => $this->user->posts()->count(),
            'decisions' => AuditLog::query()
                ->where('subject_type', 'User')->where('subject_id', $this->user->id)
                ->whereIn('action', ['admin.user_suspended', 'admin.user_reinstated', 'admin.role_changed'])
                ->orderByDesc('id')->limit(10)->get(),
        ]);
    }
}
