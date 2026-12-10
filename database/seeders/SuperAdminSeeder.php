<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'super_admin']);

        // Never a fixed default password: the repository is public.
        $password = env('SUPER_ADMIN_PASSWORD') ?: Str::password(20, symbols: false);

        $user = User::firstOrCreate(
            ['email' => env('SUPER_ADMIN_EMAIL') ?: 'mcbankske@gmail.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make($password),
                'is_superadmin' => false,
            ]
        );

        if ($user->wasRecentlyCreated && ! env('SUPER_ADMIN_PASSWORD')) {
            $this->command?->warn("Super admin {$user->email} created with password: {$password}");
            $this->command?->warn('Save it now (it is not shown again), or reset it from the installer.');
        }

        if (!$user->hasRole('super_admin')) {
            $user->assignRole($role);
        }
    }
}
