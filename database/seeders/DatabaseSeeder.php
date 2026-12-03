<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(LanguageSeeder::class);
        // Source rows and the plan catalogue belong to every install, not only to dev.
        // Sources arrive disabled: nothing is fetched until an admin runs an import or enables a source.
        $this->call(SourceSeeder::class);
        $this->call(PlanSeeder::class);

        // The first super admin comes from the environment only. Nothing is hardcoded.
        $email = env('SUPER_ADMIN_EMAIL');
        $password = env('SUPER_ADMIN_PASSWORD');
        if ($email && $password) {
            $user = User::firstOrCreate(['email' => $email], ['name' => env('SUPER_ADMIN_NAME', 'Super Admin'), 'password' => $password]);
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
            $user->syncRoles([User::ROLE_SUPER_ADMIN]);
        }
    }
}
