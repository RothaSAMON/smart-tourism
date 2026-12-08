<?php

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\Attraction;
use App\Models\Category;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AiTripPlannerTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveUser(): User
    {
        return User::factory()->create([
            'status' => UserStatusEnum::ACTIVE->value,
        ]);
    }

    /**
     * @return array{province: Province, attractions: array<int, Attraction>}
     */
    private function seedProvinceWithAttractions(User $owner): array
    {
        $province = Province::create([
            'name' => 'Siem Reap',
            'description' => 'Home of Angkor Wat',
            'status' => 'active',
        ]);

        $temples = Category::create(['name' => 'Historical & Temples', 'status' => 'active']);
        $food = Category::create(['name' => 'Food & Markets', 'status' => 'active']);

        $angkorWat = Attraction::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category_id' => $temples->id,
            'name' => 'Angkor Wat',
            'entrance_fee' => 37.00,
            'average_rating' => 4.90,
        ]);

        $bayon = Attraction::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category_id' => $temples->id,
            'name' => 'Bayon Temple',
            'entrance_fee' => 0.00,
            'average_rating' => 4.80,
        ]);

        $nightMarket = Attraction::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category_id' => $food->id,
            'name' => 'Angkor Night Market',
            'entrance_fee' => 0.00,
            'average_rating' => 4.50,
        ]);

        return [
            'province' => $province,
            'attractions' => [$angkorWat, $bayon, $nightMarket],
        ];
    }

    public function test_guests_cannot_generate_itinerary(): void
    {
        $this->postJson('/api/itineraries/generate', [
            'province_id' => 1,
            'total_days' => 2,
            'budget' => 100,
        ])->assertUnauthorized();
    }

    public function test_user_can_generate_and_save_trip_plan_via_gemini(): void
    {
        $user = $this->createActiveUser();
        ['province' => $province, 'attractions' => $attractions] = $this->seedProvinceWithAttractions($user);

        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        $geminiJson = json_encode([
            'title' => '2-Day Siem Reap Temples & Markets',
            'summary' => 'Explore ancient temples by day and local markets by night.',
            'days' => [
                [
                    'day_number' => 1,
                    'theme' => 'Angkor Heritage',
                    'tip' => 'Start at sunrise.',
                    'items' => [
                        ['attraction_id' => $attractions[0]->id, 'visit_order' => 1, 'note' => 'Sunrise at Angkor Wat.'],
                        ['attraction_id' => 999999, 'visit_order' => 2, 'note' => 'Hallucinated ID should be ignored.'],
                        ['attraction_id' => $attractions[1]->id, 'visit_order' => 3, 'note' => 'Explore Bayon faces.'],
                    ],
                ],
                [
                    'day_number' => 2,
                    'theme' => 'Evening Culture',
                    'tip' => 'Try street food.',
                    'items' => [
                        ['attraction_id' => $attractions[2]->id, 'visit_order' => 1, 'note' => 'Shop at Night Market.'],
                    ],
                ],
            ],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => $geminiJson],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        Passport::actingAs($user, [], 'api');

        $this->postJson('/api/itineraries/generate', [
            'province_id' => $province->id,
            'total_days' => 2,
            'budget' => 150,
            'interests' => ['Historical & Temples', 'Food'],
            'travel_style' => 'balanced',
            'save' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('plan.source', 'gemini')
            ->assertJsonPath('plan.title', '2-Day Siem Reap Temples & Markets')
            ->assertJsonPath('plan.estimated_entrance_cost', 37)
            ->assertJsonPath('data.title', '2-Day Siem Reap Temples & Markets')
            ->assertJsonCount(3, 'data.items');

        $this->assertDatabaseHas('itineraries', [
            'user_id' => $user->id,
            'title' => '2-Day Siem Reap Temples & Markets',
            'total_days' => 2,
        ]);

        $this->assertDatabaseCount('itinerary_items', 3);
        $this->assertDatabaseMissing('itinerary_items', ['attraction_id' => 999999]);
    }

    public function test_preview_mode_does_not_save_itinerary_to_database(): void
    {
        $user = $this->createActiveUser();
        ['province' => $province] = $this->seedProvinceWithAttractions($user);

        config(['services.gemini.api_key' => '']);

        Passport::actingAs($user, [], 'api');

        $this->postJson('/api/itineraries/generate', [
            'province_id' => $province->id,
            'total_days' => 2,
            'budget' => 100,
            'save' => false,
        ])
            ->assertOk()
            ->assertJsonPath('saved', false)
            ->assertJsonPath('plan.source', 'fallback');

        $this->assertDatabaseCount('itineraries', 0);
        $this->assertDatabaseCount('itinerary_items', 0);
    }

    public function test_falls_back_gracefully_when_gemini_api_fails(): void
    {
        $user = $this->createActiveUser();
        ['province' => $province] = $this->seedProvinceWithAttractions($user);

        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota exceeded'], 429),
        ]);

        Passport::actingAs($user, [], 'api');

        $this->postJson('/api/itineraries/generate', [
            'province_id' => $province->id,
            'total_days' => 2,
            'budget' => 100,
            'save' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('plan.source', 'fallback')
            ->assertJsonCount(3, 'data.items');
    }

    public function test_user_can_generate_trip_plan_from_simple_text_prompt_only(): void
    {
        $user = $this->createActiveUser();
        ['attractions' => $attractions] = $this->seedProvinceWithAttractions($user);

        config(['services.gemini.api_key' => 'test-gemini-key']);

        $geminiJson = json_encode([
            'title' => '3-Day Siem Reap Temples & Street Food',
            'summary' => 'A 3-day trip covering Angkor temples and night market food.',
            'total_days' => 3,
            'budget' => 150,
            'days' => [
                [
                    'day_number' => 1,
                    'theme' => 'Temples',
                    'tip' => 'Arrive early.',
                    'items' => [
                        ['attraction_id' => $attractions[0]->id, 'visit_order' => 1, 'note' => 'Visit Angkor Wat.'],
                    ],
                ],
                [
                    'day_number' => 2,
                    'theme' => 'Heritage',
                    'tip' => 'Bring water.',
                    'items' => [
                        ['attraction_id' => $attractions[1]->id, 'visit_order' => 1, 'note' => 'Visit Bayon Temple.'],
                    ],
                ],
                [
                    'day_number' => 3,
                    'theme' => 'Food',
                    'tip' => 'Go in the evening.',
                    'items' => [
                        ['attraction_id' => $attractions[2]->id, 'visit_order' => 1, 'note' => 'Explore Night Market.'],
                    ],
                ],
            ],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => $geminiJson],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        Passport::actingAs($user, [], 'api');

        // User ONLY sends a natural-language text prompt!
        $this->postJson('/api/itineraries/generate', [
            'prompt' => 'Plan a 3-day trip to Siem Reap with $150 budget, love temples and street food',
        ])
            ->assertCreated()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('plan.source', 'gemini')
            ->assertJsonPath('plan.total_days', 3)
            ->assertJsonPath('plan.budget', 150)
            ->assertJsonPath('data.total_days', 3)
            ->assertJsonPath('data.budget', 150)
            ->assertJsonCount(3, 'data.items');
    }

    public function test_rejects_inactive_province_and_empty_province(): void
    {
        $user = $this->createActiveUser();

        $inactiveProvince = Province::create(['name' => 'Inactive', 'status' => 'inactive']);
        $emptyProvince = Province::create(['name' => 'Empty Province', 'status' => 'active']);

        Passport::actingAs($user, [], 'api');

        $this->postJson('/api/itineraries/generate', [
            'province_id' => $inactiveProvince->id,
            'total_days' => 2,
            'budget' => 100,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['province_id']);

        $this->postJson('/api/itineraries/generate', [
            'province_id' => $emptyProvince->id,
            'total_days' => 2,
            'budget' => 100,
        ])
            ->assertUnprocessable();
    }
}
