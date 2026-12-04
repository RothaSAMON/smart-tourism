<?php

namespace Database\Seeders;

use App\Models\Attraction;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostLike;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;

class PostSeeder extends Seeder
{
    /*
    *
    * Command: php artisan db:seed --class=PostSeeder
    *
    */
    public function run(): void
    {
        $users = User::query()->take(4)->get();

        if ($users->isEmpty()) {
            return;
        }

        $provinces = Province::pluck('id', 'name');
        $attractions = Attraction::pluck('id', 'name');

        $posts = [
            [
                'province' => 'Siem Reap',
                'attraction' => 'Angkor Wat',
                'caption' => 'Woke up at 4:30 AM to catch sunrise over Angkor Wat — truly unforgettable! #AngkorWat #SiemReap #Cambodia',
                'hashtags' => ['AngkorWat', 'SiemReap', 'Cambodia', 'Sunrise'],
                'images' => [
                    'images/seeder/attractions/angkor-wat-1.jpg',
                    'images/seeder/attractions/angkor-wat-2.jpg',
                ],
                'comments' => [
                    'Amazing shot! Sunrise at Angkor Wat is always magical.',
                    'Adding this to my Day 1 itinerary!',
                ],
            ],
            [
                'province' => 'Preah Sihanouk',
                'attraction' => 'Koh Rong Island',
                'caption' => 'Crystal clear turquoise water and white sand at Koh Rong Island today. Pure paradise! #KohRong #IslandLife #Cambodia',
                'hashtags' => ['KohRong', 'IslandLife', 'Cambodia', 'Beach'],
                'images' => [
                    'images/seeder/attractions/koh-rong-island-1.jpg',
                    'images/seeder/attractions/koh-rong-island-2.jpg',
                ],
                'comments' => [
                    'Which ferry did you take from Sihanoukville?',
                ],
            ],
            [
                'province' => 'Kep',
                'attraction' => 'Kep Crab Market',
                'caption' => 'Fresh blue crab with Kampot green pepper straight from Kep Crab Market. Best seafood in Cambodia! #Kep #KampotPepper #Foodie',
                'hashtags' => ['Kep', 'KampotPepper', 'Foodie', 'CambodiaFood'],
                'images' => [
                    'images/seeder/attractions/kep-crab-market-1.jpg',
                    'images/seeder/attractions/kep-crab-market-2.jpg',
                ],
                'comments' => [
                    'My favorite dish in Kep!',
                    'Looks so delicious, definitely visiting next weekend.',
                ],
            ],
            [
                'province' => 'Phnom Penh',
                'attraction' => 'Royal Palace of Cambodia',
                'caption' => 'Exploring the golden roofs and peaceful gardens of the Royal Palace in Phnom Penh. #PhnomPenh #RoyalPalace #KhmerCulture',
                'hashtags' => ['PhnomPenh', 'RoyalPalace', 'KhmerCulture'],
                'images' => [
                    'images/seeder/attractions/royal-palace-of-cambodia-1.jpg',
                    'images/seeder/attractions/royal-palace-of-cambodia-2.jpg',
                ],
                'comments' => [
                    'So peaceful in the morning!',
                ],
            ],
            [
                'province' => 'Mondulkiri',
                'attraction' => 'Bousra Waterfall',
                'caption' => 'Cool highland breeze and the mighty Bousra Waterfall in Mondulkiri! Nature lovers must visit. #Mondulkiri #BousraWaterfall #EcoTourism',
                'hashtags' => ['Mondulkiri', 'BousraWaterfall', 'EcoTourism', 'Nature'],
                'images' => [
                    'images/seeder/attractions/bousra-waterfall-1.jpg',
                    'images/seeder/attractions/bousra-waterfall-2.jpg',
                ],
                'comments' => [
                    'How are the roads to Bousra Waterfall this season?',
                ],
            ],
        ];

        foreach ($posts as $index => $item) {
            $author = $users[$index % $users->count()];

            $post = Post::updateOrCreate(
                [
                    'user_id' => $author->id,
                    'caption' => $item['caption'],
                ],
                [
                    'province_id' => $provinces[$item['province']] ?? null,
                    'attraction_id' => $attractions[$item['attraction']] ?? null,
                    'hashtags' => $item['hashtags'],
                    'images' => $item['images'],
                    'status' => 'active',
                ]
            );

            // Seed sample likes
            foreach ($users->take(min(3, $users->count())) as $liker) {
                PostLike::firstOrCreate([
                    'post_id' => $post->id,
                    'user_id' => $liker->id,
                ]);
            }

            // Seed sample comments
            foreach ($item['comments'] as $cIndex => $body) {
                $commenter = $users[($index + $cIndex + 1) % $users->count()];
                PostComment::firstOrCreate([
                    'post_id' => $post->id,
                    'user_id' => $commenter->id,
                    'body' => $body,
                ]);
            }
        }
    }
}
