<?php

namespace Database\Seeders\Permissions;

use App\Enums\RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class TestimonialPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * php artisan db:seed --class="Database\Seeders\Permissions\TestimonialPermissionSeeder"
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guardName = config('auth.defaults.guard') ?: 'web';
        $roles = [
            Role::firstOrCreate(['name' => RoleEnum::DEVELOPER->value, 'guard_name' => $guardName])->id,
            Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => $guardName])->id,
        ];

        $permissionName = 'testimonials';
        $actions = ['view', 'preview', 'create', 'edit', 'delete'];

        foreach ($actions as $action) {
            $permission = Permission::updateOrCreate(
                ['name' => "$action $permissionName"],
                ['guard_name' => $guardName]
            );

            $permission->roles()->syncWithoutDetaching($roles);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
