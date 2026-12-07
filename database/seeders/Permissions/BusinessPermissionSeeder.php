<?php

namespace Database\Seeders\Permissions;

use App\Enums\RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class BusinessPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * php artisan db:seed --class="Database\Seeders\Permissions\BusinessPermissionSeeder"
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guardName = config('auth.defaults.guard') ?: 'web';
        $developerId = Role::firstOrCreate(['name' => RoleEnum::DEVELOPER->value, 'guard_name' => $guardName])->id;
        $adminId = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => $guardName])->id;
        $businessOwnerId = Role::firstOrCreate(['name' => RoleEnum::BUSINESS_OWNER->value, 'guard_name' => $guardName])->id;
        $userId = Role::firstOrCreate(['name' => RoleEnum::USER->value, 'guard_name' => $guardName])->id;

        $permissionName = 'businesses';
        $actionRoles = [
            'view' => [$developerId, $adminId, $businessOwnerId, $userId],
            'preview' => [$developerId, $adminId, $businessOwnerId, $userId],
            'create' => [$developerId, $adminId, $businessOwnerId],
            'edit' => [$developerId, $adminId, $businessOwnerId],
            'delete' => [$developerId, $adminId, $businessOwnerId],
        ];

        foreach ($actionRoles as $action => $roles) {
            $this->generatePermission(
                ['name' => "$action $permissionName"],
                ['guard_name' => $guardName],
                $roles
            );
        }
    }

    /**
     * Generate or update a permission and associate roles.
     *
     * @param  array<string, mixed>  $whereName
     * @param  array<string, mixed>  $extraData
     * @param  array<int, int>  $roles
     */
    private function generatePermission(array $whereName, array $extraData, array $roles = []): void
    {
        $permission = Permission::updateOrCreate($whereName, $extraData);

        if (count($roles) > 0) {
            $permission->roles()->syncWithoutDetaching($roles);
        }
    }
}
