<?php

namespace Database\Seeders;

use App\Models\Testimonial;
use Illuminate\Database\Seeder;

class TestimonialSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $testimonials = [
            [
                'name' => 'Sophea Chan',
                'address' => 'Phnom Penh, Cambodia',
                'photo' => null,
                'description' => 'Smart Tourism made planning our 3-day Siem Reap temple trip effortless. The AI itinerary saved us hours of research!',
                'rating' => 5,
                'status' => 'active',
            ],
            [
                'name' => 'Dara Sok',
                'address' => 'Siem Reap, Cambodia',
                'photo' => null,
                'description' => 'Easy to discover hidden gems in Kampot and Kep, and booking local hotels directly with the owners was super smooth.',
                'rating' => 5,
                'status' => 'active',
            ],
            [
                'name' => 'Emily Nguyen',
                'address' => 'Ho Chi Minh City, Vietnam',
                'photo' => null,
                'description' => 'Loved saving my favorite attractions and events in one place. Great guide for first-time visitors to Cambodia.',
                'rating' => 4,
                'status' => 'active',
            ],
            [
                'name' => 'Vanna Keo',
                'address' => 'Battambang, Cambodia',
                'photo' => null,
                'description' => 'Very helpful platform for exploring local culture, festivals, and authentic restaurants across every province.',
                'rating' => 5,
                'status' => 'active',
            ],
        ];

        foreach ($testimonials as $item) {
            Testimonial::updateOrCreate(
                ['name' => $item['name'], 'address' => $item['address']],
                $item
            );
        }
    }
}
