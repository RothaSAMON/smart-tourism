<?php

namespace Database\Seeders\Permissions;

use App\Enums\RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class StatusPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * php artisan db:seed --class="Database\Seeders\Permissions\StatusPermissionSeeder"
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guardName = config('auth.defaults.guard') ?: 'web';
        $roles = [
            Role::firstOrCreate(['name' => RoleEnum::DEVELOPER->value, 'guard_name' => $guardName])->id,
            Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => $guardName])->id,
        ];

        $permission = Permission::updateOrCreate(
            ['name' => 'edit status'],
            ['guard_name' => $guardName]
        );

        $permission->roles()->syncWithoutDetaching($roles);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
