<?php

use App\Livewire\Admin\Users as AdminUsers;
use App\Models\AuditLog;
use App\Models\CandidateProfile;
use App\Models\User;
use Livewire\Livewire;

it('redirects guests to login for protected pages', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));
})->with(['/dashboard', '/profile', '/settings/security', '/settings/privacy', '/admin', '/admin/users', '/admin/audit-logs']);

it('forbids candidates from every admin page', function (string $path) {
    $this->actingAs(makeUser())->get($path)->assertForbidden();
})->with(['/admin', '/admin/users', '/admin/audit-logs']);

it('lets admins and super admins into the admin area', function (string $role) {
    $this->actingAs(makeUser($role))->get('/admin')->assertOk();
    $this->actingAs(makeUser($role))->get('/admin/users')->assertOk();
})->with(['admin', 'super_admin']);

it('only allows super admins to change roles, and audits it', function () {
    $super = makeUser('super_admin');
    $admin = makeUser('admin');
    $target = makeUser();

    Livewire::actingAs($admin)->test(AdminUsers::class)->call('setRole', $target->id, 'admin')->assertForbidden();
    expect($target->fresh()->hasRole('candidate'))->toBeTrue();

    Livewire::actingAs($super)->test(AdminUsers::class)->call('setRole', $target->id, 'admin');
    expect($target->fresh()->hasRole('admin'))->toBeTrue();
    expect(AuditLog::where('action', 'admin.role_changed')->where('actor_id', $super->id)->where('subject_id', $target->id)->exists())->toBeTrue();
});

it('does not let a super admin change their own role', function () {
    $super = makeUser('super_admin');
    Livewire::actingAs($super)->test(AdminUsers::class)->call('setRole', $super->id, 'candidate')->assertForbidden();
});

it('rejects unknown roles', function () {
    $super = makeUser('super_admin');
    $target = makeUser();
    Livewire::actingAs($super)->test(AdminUsers::class)->call('setRole', $target->id, 'owner')->assertStatus(422);
});

it('lets admins suspend candidates but not super admins', function () {
    $admin = makeUser('admin');
    $candidate = makeUser();
    $super = makeUser('super_admin');

    // Suspension now needs a reason, so it goes through startSuspend -> suspend.
    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('startSuspend', $candidate->id)
        ->set('reason', 'Repeated spam reports from this account.')
        ->call('suspend');
    expect($candidate->fresh()->status)->toBe('suspended');

    Livewire::actingAs($admin)->test(AdminUsers::class)->call('startSuspend', $super->id)->assertForbidden();
    expect($super->fresh()->status)->toBe('active');
});

it('logs out suspended users on their next request', function () {
    $user = makeUser('candidate', ['status' => 'suspended']);
    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('denies one candidate access to another candidate profile via policy', function () {
    $a = makeUser();
    $b = makeUser();
    expect($a->can('view', $b->candidateProfile))->toBeFalse()
        ->and($a->can('update', $b->candidateProfile))->toBeFalse()
        ->and($a->can('update', $a->candidateProfile))->toBeTrue();
});

it('does not let admin or super admin roles read candidate profiles through the policy', function () {
    $super = makeUser('super_admin');
    $c = makeUser();
    expect($super->can('view', $c->candidateProfile))->toBeFalse();
});

it('seeds the three roles and permissions', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    expect(\Spatie\Permission\Models\Role::pluck('name')->sort()->values()->all())->toBe(['admin', 'candidate', 'super_admin'])
        ->and(\Spatie\Permission\Models\Role::findByName('candidate')->permissions)->toHaveCount(0)
        ->and(\Spatie\Permission\Models\Role::findByName('admin')->hasPermissionTo('roles.assign'))->toBeFalse()
        ->and(\Spatie\Permission\Models\Role::findByName('super_admin')->hasPermissionTo('roles.assign'))->toBeTrue();
});
