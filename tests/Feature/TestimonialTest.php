<?php

namespace Tests\Feature;

use App\Models\Testimonial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestimonialTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_can_list_only_active_testimonials_with_filters(): void
    {
        $activeFiveStar = Testimonial::create([
            'name' => 'Sophea Chan',
            'address' => 'Phnom Penh, Cambodia',
            'photo' => 'images/seeder/testimonials/sophea.jpg',
            'description' => 'Amazing smart tourism guide for Angkor Wat!',
            'rating' => 5,
            'status' => 'active',
        ]);

        $activeFourStar = Testimonial::create([
            'name' => 'Dara Sok',
            'address' => 'Kampot, Cambodia',
            'photo' => null,
            'description' => 'Very useful for finding local hotels.',
            'rating' => 4,
            'status' => 'active',
        ]);

        Testimonial::create([
            'name' => 'Hidden User',
            'address' => 'Kep, Cambodia',
            'photo' => null,
            'description' => 'Inactive testimonial should not appear.',
            'rating' => 5,
            'status' => 'inactive',
        ]);

        // List returns only active testimonials
        $this->getJson('/api/testimonials')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $activeFiveStar->id, 'name' => 'Sophea Chan', 'rating' => 5])
            ->assertJsonFragment(['id' => $activeFourStar->id, 'name' => 'Dara Sok', 'rating' => 4]);

        // Filter by rating
        $this->getJson('/api/testimonials?rating=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeFiveStar->id)
            ->assertJsonPath('data.0.address', 'Phnom Penh, Cambodia');

        // Search by address/description
        $this->getJson('/api/testimonials?search=Kampot')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeFourStar->id);
    }

    public function test_public_can_view_single_active_testimonial_but_not_inactive(): void
    {
        $active = Testimonial::create([
            'name' => 'Sophea Chan',
            'address' => 'Phnom Penh, Cambodia',
            'photo' => 'https://example.com/avatar.jpg',
            'description' => 'Loved the trip planner!',
            'rating' => 5,
            'status' => 'active',
        ]);

        $inactive = Testimonial::create([
            'name' => 'Hidden User',
            'address' => 'Siem Reap, Cambodia',
            'description' => 'Hidden feedback.',
            'rating' => 3,
            'status' => 'inactive',
        ]);

        $this->getJson("/api/testimonials/{$active->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $active->id)
            ->assertJsonPath('data.name', 'Sophea Chan')
            ->assertJsonPath('data.address', 'Phnom Penh, Cambodia')
            ->assertJsonPath('data.photo_url', 'https://example.com/avatar.jpg')
            ->assertJsonPath('data.description', 'Loved the trip planner!')
            ->assertJsonPath('data.rating', 5);

        $this->getJson("/api/testimonials/{$inactive->id}")
            ->assertNotFound();
    }
}
