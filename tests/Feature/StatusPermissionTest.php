<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use App\Models\Business;
use App\Models\Post;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\Permissions\StatusPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StatusPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_assigns_edit_status_only_to_developer_and_admin(): void
    {
        Role::firstOrCreate(['name' => RoleEnum::BUSINESS_OWNER->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RoleEnum::USER->value, 'guard_name' => 'web']);

        $this->seed(StatusPermissionSeeder::class);

        $developer = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $developer->assignRole(RoleEnum::DEVELOPER->value);

        $admin = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $admin->assignRole(RoleEnum::ADMIN->value);

        $businessOwner = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $businessOwner->assignRole(RoleEnum::BUSINESS_OWNER->value);

        $normalUser = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $normalUser->assignRole(RoleEnum::USER->value);

        $this->assertTrue($developer->canEditStatus());
        $this->assertTrue($admin->canEditStatus());
        $this->assertFalse($businessOwner->canEditStatus());
        $this->assertFalse($normalUser->canEditStatus());
    }

    public function test_only_users_with_edit_status_permission_can_change_business_and_post_status(): void
    {
        $this->seed(StatusPermissionSeeder::class);

        $owner = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $admin = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $admin->assignRole(RoleEnum::ADMIN->value);

        $province = Province::create(['name' => 'Siem Reap', 'status' => 'active']);

        $business = Business::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category' => 'Hotel',
            'name' => 'My Pending Hotel',
            'address' => 'Siem Reap',
            'phone' => '012345678',
            'website' => 'https://example.com',
            'status' => 'pending',
        ]);

        $post = Post::create([
            'user_id' => $owner->id,
            'caption' => 'Hello Cambodia',
            'status' => 'active',
        ]);

        // Owner without 'edit status' cannot change business or post status
        Passport::actingAs($owner, [], 'api');

        $this->putJson("/api/businesses/{$business->id}", ['status' => 'active'])
            ->assertForbidden();

        $this->putJson("/api/businesses/{$business->id}", ['name' => 'Renamed Hotel'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Hotel')
            ->assertJsonPath('data.status', 'pending');

        $this->putJson("/api/posts/{$post->id}", ['status' => 'hidden'])
            ->assertForbidden();

        $this->putJson("/api/posts/{$post->id}", ['caption' => 'Updated caption'])
            ->assertOk()
            ->assertJsonPath('data.caption', 'Updated caption')
            ->assertJsonPath('data.status', 'active');

        // Admin (with 'edit status') CAN change both business and post status
        Passport::actingAs($admin, [], 'api');

        $this->putJson("/api/businesses/{$business->id}", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->putJson("/api/posts/{$post->id}", ['status' => 'hidden'])
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden');
    }
}
