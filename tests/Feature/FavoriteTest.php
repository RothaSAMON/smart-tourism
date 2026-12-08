<?php

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\Attraction;
use App\Models\Business;
use App\Models\Category;
use App\Models\Event;
use App\Models\Favorite;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FavoriteTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveUser(): User
    {
        return User::factory()->create([
            'status' => UserStatusEnum::ACTIVE->value,
        ]);
    }

    /**
     * @return array{province: Province, category: Category, attraction: Attraction, business: Business, event: Event}
     */
    private function createFavoritableItems(User $owner): array
    {
        $province = Province::create([
            'name' => 'Siem Reap',
            'description' => 'Home of Angkor Wat',
            'image' => 'images/seeder/provinces/siem-reap.jpg',
        ]);

        $category = Category::create([
            'name' => 'Historical',
            'description' => 'Historical temples',
        ]);

        $attraction = Attraction::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category_id' => $category->id,
            'name' => 'Angkor Wat',
            'description' => 'Temple complex',
            'address' => 'Siem Reap',
        ]);

        $business = Business::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category' => 'Hotel',
            'name' => 'Angkor Boutique Hotel',
            'address' => 'Pub Street',
            'phone' => '012345678',
            'website' => 'https://example.com',
            'status' => 'active',
        ]);

        $event = Event::create([
            'province_id' => $province->id,
            'title' => 'Water Festival',
            'description' => 'Annual boat racing festival',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'location' => 'Siem Reap River',
        ]);

        return compact('province', 'category', 'attraction', 'business', 'event');
    }

    public function test_guests_cannot_access_favorite_endpoints(): void
    {
        $this->getJson('/api/favorites')->assertUnauthorized();
        $this->postJson('/api/favorites/toggle', ['type' => 'attraction', 'id' => 1])->assertUnauthorized();
        $this->deleteJson('/api/favorites/1')->assertUnauthorized();
    }

    public function test_user_can_toggle_favorites_for_attraction_business_and_event(): void
    {
        $user = $this->createActiveUser();
        $items = $this->createFavoritableItems($user);

        Passport::actingAs($user, [], 'api');

        foreach ([
            ['type' => 'attraction', 'model' => $items['attraction']],
            ['type' => 'business', 'model' => $items['business']],
            ['type' => 'event', 'model' => $items['event']],
        ] as $case) {
            // Save to favorites
            $this->postJson('/api/favorites/toggle', [
                'type' => $case['type'],
                'id' => $case['model']->id,
            ])
                ->assertOk()
                ->assertJson([
                    'is_favorited' => true,
                    'favorites_count' => 1,
                    'type' => $case['type'],
                    'id' => $case['model']->id,
                ]);

            $this->assertDatabaseHas('favorites', [
                'user_id' => $user->id,
                'favoritable_type' => $case['model']::class,
                'favoritable_id' => $case['model']->id,
            ]);

            // Remove from favorites
            $this->postJson('/api/favorites/toggle', [
                'type' => $case['type'],
                'id' => $case['model']->id,
            ])
                ->assertOk()
                ->assertJson([
                    'is_favorited' => false,
                    'favorites_count' => 0,
                    'type' => $case['type'],
                    'id' => $case['model']->id,
                ]);

            $this->assertDatabaseMissing('favorites', [
                'user_id' => $user->id,
                'favoritable_type' => $case['model']::class,
                'favoritable_id' => $case['model']->id,
            ]);
        }
    }

    public function test_user_can_list_and_filter_own_favorites(): void
    {
        $user = $this->createActiveUser();
        $otherUser = $this->createActiveUser();
        $items = $this->createFavoritableItems($user);

        Favorite::create([
            'user_id' => $user->id,
            'favoritable_type' => Attraction::class,
            'favoritable_id' => $items['attraction']->id,
        ]);

        Favorite::create([
            'user_id' => $user->id,
            'favoritable_type' => Business::class,
            'favoritable_id' => $items['business']->id,
        ]);

        Favorite::create([
            'user_id' => $otherUser->id,
            'favoritable_type' => Event::class,
            'favoritable_id' => $items['event']->id,
        ]);

        Passport::actingAs($user, [], 'api');

        $this->getJson('/api/favorites')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/favorites?type=attraction')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'attraction')
            ->assertJsonPath('data.0.item.id', $items['attraction']->id)
            ->assertJsonPath('data.0.item.is_favorited', true);
    }

    public function test_user_can_delete_own_favorite_but_not_another_users_favorite(): void
    {
        $user = $this->createActiveUser();
        $otherUser = $this->createActiveUser();
        $items = $this->createFavoritableItems($user);

        $ownFavorite = Favorite::create([
            'user_id' => $user->id,
            'favoritable_type' => Attraction::class,
            'favoritable_id' => $items['attraction']->id,
        ]);

        $otherFavorite = Favorite::create([
            'user_id' => $otherUser->id,
            'favoritable_type' => Business::class,
            'favoritable_id' => $items['business']->id,
        ]);

        Passport::actingAs($user, [], 'api');

        $this->deleteJson("/api/favorites/{$otherFavorite->id}")
            ->assertForbidden();

        $this->deleteJson("/api/favorites/{$ownFavorite->id}")
            ->assertOk();

        $this->assertDatabaseMissing('favorites', ['id' => $ownFavorite->id]);
        $this->assertDatabaseHas('favorites', ['id' => $otherFavorite->id]);
    }

    public function test_item_endpoints_return_is_favorited_and_favorites_count(): void
    {
        $user = $this->createActiveUser();
        $items = $this->createFavoritableItems($user);

        Favorite::create([
            'user_id' => $user->id,
            'favoritable_type' => Attraction::class,
            'favoritable_id' => $items['attraction']->id,
        ]);

        Favorite::create([
            'user_id' => $user->id,
            'favoritable_type' => Business::class,
            'favoritable_id' => $items['business']->id,
        ]);

        Favorite::create([
            'user_id' => $user->id,
            'favoritable_type' => Event::class,
            'favoritable_id' => $items['event']->id,
        ]);

        // Guest sees is_favorited = false, favorites_count = 1
        $this->getJson("/api/attractions/{$items['attraction']->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorited', false)
            ->assertJsonPath('data.favorites_count', 1);

        // Authenticated user sees is_favorited = true, favorites_count = 1
        Passport::actingAs($user, [], 'api');

        $this->getJson('/api/attractions')
            ->assertOk()
            ->assertJsonPath('data.0.is_favorited', true)
            ->assertJsonPath('data.0.favorites_count', 1);

        $this->getJson("/api/attractions/{$items['attraction']->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.favorites_count', 1);

        $this->getJson('/api/businesses')
            ->assertOk()
            ->assertJsonPath('data.0.is_favorited', true)
            ->assertJsonPath('data.0.favorites_count', 1);

        $this->getJson("/api/businesses/{$items['business']->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.favorites_count', 1);

        $this->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.0.is_favorited', true)
            ->assertJsonPath('data.0.favorites_count', 1);

        $this->getJson("/api/events/{$items['event']->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorited', true)
            ->assertJsonPath('data.favorites_count', 1);
    }

    public function test_toggle_validates_type_and_item_existence(): void
    {
        $user = $this->createActiveUser();

        Passport::actingAs($user, [], 'api');

        $this->postJson('/api/favorites/toggle', [
            'type' => 'invalid_type',
            'id' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        $this->postJson('/api/favorites/toggle', [
            'type' => 'attraction',
            'id' => 999999,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id']);
    }
}
