<?php

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\Business;
use App\Models\Category;
use App\Models\Favorite;
use App\Models\Post;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ActiveStatusFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_provinces_api_only_returns_active_provinces(): void
    {
        $active = Province::create([
            'name' => 'Siem Reap',
            'description' => 'Active province',
            'status' => 'active',
        ]);

        $inactive = Province::create([
            'name' => 'Inactive Province',
            'description' => 'Hidden province',
            'status' => 'inactive',
        ]);

        $this->getJson('/api/provinces')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson('/api/provinces?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson("/api/provinces/{$active->id}")->assertOk();
        $this->getJson("/api/provinces/{$inactive->id}")->assertNotFound();
    }

    public function test_categories_api_only_returns_active_categories(): void
    {
        $active = Category::create([
            'name' => 'Temples',
            'description' => 'Active category',
            'status' => 'active',
        ]);

        $inactive = Category::create([
            'name' => 'Hidden Category',
            'description' => 'Inactive category',
            'status' => 'inactive',
        ]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson("/api/categories/{$active->id}")->assertOk();
        $this->getJson("/api/categories/{$inactive->id}")->assertNotFound();
    }

    public function test_businesses_api_only_returns_active_businesses(): void
    {
        $owner = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);
        $province = Province::create(['name' => 'Kampot', 'status' => 'active']);

        $active = Business::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category' => 'Hotel',
            'name' => 'Active Hotel',
            'address' => 'Kampot',
            'phone' => '012345678',
            'website' => 'https://example.com',
            'status' => 'active',
        ]);

        $pending = Business::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category' => 'Hotel',
            'name' => 'Pending Hotel',
            'address' => 'Kampot',
            'phone' => '012345679',
            'website' => 'https://example.com',
            'status' => 'pending',
        ]);

        $this->getJson('/api/businesses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson('/api/businesses?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson("/api/businesses/{$active->id}")->assertOk();
        $this->getJson("/api/businesses/{$pending->id}")->assertNotFound();

        // Favorites also exclude non-active businesses, and booking a pending business is rejected
        Favorite::create([
            'user_id' => $owner->id,
            'favoritable_type' => Business::class,
            'favoritable_id' => $pending->id,
        ]);

        Passport::actingAs($owner, [], 'api');

        $this->getJson('/api/favorites')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson('/api/bookings', [
            'business_id' => $pending->id,
            'booking_date' => now()->addDays(2)->toDateString(),
            'people' => 2,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['business_id']);
    }

    public function test_posts_api_only_returns_active_posts(): void
    {
        $user = User::factory()->create(['status' => UserStatusEnum::ACTIVE->value]);

        $active = Post::create([
            'user_id' => $user->id,
            'caption' => 'Active post',
            'status' => 'active',
        ]);

        $hidden = Post::create([
            'user_id' => $user->id,
            'caption' => 'Hidden post',
            'status' => 'hidden',
        ]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson("/api/posts/{$active->id}")->assertOk();
        $this->getJson("/api/posts/{$hidden->id}")->assertNotFound();
    }
}
