<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /*
    *
    * Command: php artisan db:seed --class=CategorySeeder
    *
    */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Historical & Temples',
                'image' => 'images/seeder/categories/historical-temples.jpg',
                'description' => 'Ancient Angkorian temples, archaeological ruins, and historic Khmer monuments.',
                'status' => 'active',
            ],
            [
                'name' => 'Beaches & Islands',
                'image' => 'images/seeder/categories/beaches-islands.jpg',
                'description' => 'Tropical islands, coastal beaches, snorkeling reefs, and seaside getaways.',
                'status' => 'active',
            ],
            [
                'name' => 'Nature & Wildlife',
                'image' => 'images/seeder/categories/nature-wildlife.jpg',
                'description' => 'National parks, waterfalls, volcanic lakes, and ethical wildlife sanctuaries.',
                'status' => 'active',
            ],
            [
                'name' => 'Culture & Museums',
                'image' => 'images/seeder/categories/culture-museums.jpg',
                'description' => 'Royal palaces, national museums, pagodas, traditional arts, and local heritage sites.',
                'status' => 'active',
            ],
            [
                'name' => 'Food & Markets',
                'image' => 'images/seeder/categories/food-markets.jpg',
                'description' => 'Traditional markets, street food streets, seafood hubs, and culinary experiences.',
                'status' => 'active',
            ],
            [
                'name' => 'Adventure & Eco-Tourism',
                'image' => 'images/seeder/categories/adventure-eco-tourism.jpg',
                'description' => 'Jungle trekking, kayaking, bamboo trains, zip-lining, and community eco-tours.',
                'status' => 'active',
            ],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(
                ['name' => $category['name']],
                $category
            );
        }
    }
}
