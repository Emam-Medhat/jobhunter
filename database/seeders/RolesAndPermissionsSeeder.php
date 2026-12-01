<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'users.view', 'users.manage', 'roles.assign', 'audit.view',
        'sources.manage', 'jobs.manage', 'system.monitor', 'plans.manage',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $p) {
            Permission::findOrCreate($p, 'web');
        }

        Role::findOrCreate(User::ROLE_CANDIDATE, 'web');
        Role::findOrCreate(User::ROLE_ADMIN, 'web')->syncPermissions(
            ['users.view', 'users.manage', 'audit.view', 'sources.manage', 'jobs.manage', 'system.monitor']
        );
        Role::findOrCreate(User::ROLE_SUPER_ADMIN, 'web')->syncPermissions(self::PERMISSIONS);
    }
}
