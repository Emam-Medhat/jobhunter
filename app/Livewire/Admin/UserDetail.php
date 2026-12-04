<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Admin\StaffDataAccess;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class UserDetail extends Component
{
    public User $user;

    public bool $suspending = false;

    public string $reason = '';

    /** Personal data stays hidden until a reason is given and logged. Locked: the browser cannot flip it. */
    #[Locked]
    public bool $unlocked = false;

    public string $accessReason = '';

    public string $accessTicket = '';   // optional reference, e.g. a support ticket number

    public function mount(User $user): void
    {
        $this->authorize('viewAny', User::class);
        $this->user = $user->load(['roles', 'suspendedBy']);
    }

    public function unlock(): void
    {
        $this->authorize('viewAny', User::class);
        $this->validate(['accessReason' => 'required|string|min:10|max:500', 'accessTicket' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9#_\-\/. ]+$/']], [
            'accessTicket.regex' => __('The ticket reference can use letters, numbers and - _ # / . only.'),
            'accessReason.required' => __('Write why you need to see this person\'s data.'),
            'accessReason.min' => __('The reason needs at least 10 characters.'),
        ]);
        if (StaffDataAccess::tooMany(auth()->user())) {
            $this->addError('accessReason', __('Too many data views this hour. Try again later.'));

            return;
        }
        StaffDataAccess::unlock(auth()->user(), $this->user, $this->accessReason, $this->accessTicket);   // audit row first, data after
        $this->unlocked = true;
        $this->accessReason = '';
        $this->accessTicket = '';
    }

    public function lock(): void
    {
        $this->unlocked = false;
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
            'applications' => $this->unlocked ? $this->user->applications()->with('job:id,title')->limit(5)->get() : collect(),
            'applicationCount' => $this->user->applications()->count(),
            'posts' => $this->unlocked ? $this->user->posts()->limit(5)->get() : collect(),
            'postCount' => $this->user->posts()->count(),
            'decisions' => AuditLog::query()
                ->where('subject_type', 'User')->where('subject_id', $this->user->id)
                ->whereIn('action', ['admin.user_suspended', 'admin.user_reinstated', 'admin.role_changed', 'admin.user_data_viewed'])
                ->with('actor:id,name')->orderByDesc('id')->limit(10)->get(),
        ]);
    }
}
