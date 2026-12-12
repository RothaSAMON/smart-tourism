<?php

namespace Database\Seeders;

use App\Models\Province;
use Illuminate\Database\Seeder;

class ProvinceSeeder extends Seeder
{
    /*
    *
    * Command: php artisan db:seed --class=ProvinceSeeder
    *
    */
    public function run(): void
    {
        // Normalize previous spelling variants before upserting so no duplicate rows are created
        Province::where('name', 'Takéo')->update(['name' => 'Takeo']);
        Province::where('name', 'Tboung Khmum')->update(['name' => 'Tbong Khmum']);

        $provinces = [
            [
                'name' => 'Banteay Meanchey',
                'khmer_name' => 'បន្ទាយមានជ័យ',
                'capital' => 'Serei Saophoan',
                'image' => 'images/seeder/provinces/banteay-meanchey.jpg',
                'description' => 'A northwestern border province home to the grand 12th-century Banteay Chhmar temple complex and traditional silk weaving villages.',
                'status' => 'active',
            ],
            [
                'name' => 'Battambang',
                'khmer_name' => 'បាត់ដំបង',
                'capital' => 'Battambang',
                'image' => 'images/seeder/provinces/battambang.jpg',
                'description' => 'Cambodia\'s cultural and arts hub featuring French colonial shophouses, the famous Bamboo Train, bat caves, and lush rice paddies.',
                'status' => 'active',
            ],
            [
                'name' => 'Kampong Cham',
                'khmer_name' => 'កំពង់ចាម',
                'capital' => 'Kampong Cham',
                'image' => 'images/seeder/provinces/kampong-cham.jpg',
                'description' => 'A tranquil Mekong River province known for its seasonal bamboo bridge to Koh Pen Island, Nokor Bachey Temple, and rural charm.',
                'status' => 'active',
            ],
            [
                'name' => 'Kampong Chhnang',
                'khmer_name' => 'កំពង់ឆ្នាំង',
                'capital' => 'Kampong Chhnang',
                'image' => 'images/seeder/provinces/kampong-chhnang.jpg',
                'description' => 'A central province on the Tonle Sap River celebrated for traditional Khmer pottery craftsmanship and scenic floating villages.',
                'status' => 'active',
            ],
            [
                'name' => 'Kampong Speu',
                'khmer_name' => 'កំពង់ស្ពឺ',
                'capital' => 'Chbar Mon',
                'image' => 'images/seeder/provinces/kampong-speu.jpg',
                'description' => 'A highland gateway west of Phnom Penh featuring pine forests in Kirirom National Park, Phnom Aural, and palm sugar villages.',
                'status' => 'active',
            ],
            [
                'name' => 'Kampong Thom',
                'khmer_name' => 'កំពង់ធំ',
                'capital' => 'Steung Saen',
                'image' => 'images/seeder/provinces/kampong-thom.jpg',
                'description' => 'Cambodia\'s second-largest province by area, renowned for the UNESCO-listed pre-Angkorian brick temples of Sambor Prei Kuk.',
                'status' => 'active',
            ],
            [
                'name' => 'Kampot',
                'khmer_name' => 'កំពត',
                'capital' => 'Kampot',
                'image' => 'images/seeder/provinces/kampot.jpg',
                'description' => 'A laid-back riverside town famous for world-renowned Kampot pepper plantations, colonial architecture, and Bokor National Park.',
                'status' => 'active',
            ],
            [
                'name' => 'Kandal',
                'khmer_name' => 'កណ្ដាល',
                'capital' => 'Ta Khmau',
                'image' => 'images/seeder/provinces/kandal.jpg',
                'description' => 'Surrounding Phnom Penh, Kandal is home to the former royal capital at Oudong Mountain, silk-weaving islands, and riverside pagodas.',
                'status' => 'active',
            ],
            [
                'name' => 'Kep',
                'khmer_name' => 'កែប',
                'capital' => 'Kep',
                'image' => 'images/seeder/provinces/kep.jpg',
                'description' => 'A peaceful coastal province celebrated for its fresh seafood at the Crab Market, Kep National Park, and Rabbit Island (Koh Tonsay).',
                'status' => 'active',
            ],
            [
                'name' => 'Koh Kong',
                'khmer_name' => 'កោះកុង',
                'capital' => 'Khemarak Phoumin',
                'image' => 'images/seeder/provinces/koh-kong.jpg',
                'description' => 'An eco-tourism paradise bordering the Cardamom Mountains with mangrove forests, floating eco-lodges, and the Tatai Waterfall.',
                'status' => 'active',
            ],
            [
                'name' => 'Kratié',
                'khmer_name' => 'ក្រចេះ',
                'capital' => 'Kratié',
                'image' => 'images/seeder/provinces/kratie.jpg',
                'description' => 'A serene Mekong River province famous for rare Irrawaddy freshwater dolphins at Kampi, Koh Trong island, and French colonial riverfront.',
                'status' => 'active',
            ],
            [
                'name' => 'Mondulkiri',
                'khmer_name' => 'មណ្ឌលគិរី',
                'capital' => 'Senmonorom',
                'image' => 'images/seeder/provinces/mondulkiri.jpg',
                'description' => 'A highland province in eastern Cambodia known for rolling hills, ethical elephant sanctuaries, indigenous Bunong culture, and Bousra Waterfall.',
                'status' => 'active',
            ],
            [
                'name' => 'Oddar Meanchey',
                'khmer_name' => 'ឧត្តរមានជ័យ',
                'capital' => 'Samraong',
                'image' => 'images/seeder/provinces/oddar-meanchey.jpg',
                'description' => 'A northern province along the Dângrêk Mountains featuring remote Angkorian ruins like Ta Moan Thom and community-protected forests.',
                'status' => 'active',
            ],
            [
                'name' => 'Pailin',
                'khmer_name' => 'ប៉ៃលិន',
                'capital' => 'Pailin',
                'image' => 'images/seeder/provinces/pailin.jpg',
                'description' => 'A picturesque western province at the foot of the Cardamom Mountains known for hilltop Phnom Yat Pagoda, waterfalls, and gemstone heritage.',
                'status' => 'active',
            ],
            [
                'name' => 'Phnom Penh',
                'khmer_name' => 'ភ្នំពេញ',
                'capital' => 'Phnom Penh',
                'image' => 'images/seeder/provinces/phnom-penh.jpg',
                'description' => 'The vibrant capital and autonomous municipality of Cambodia at the confluence of the Mekong and Tonle Sap rivers, featuring the Royal Palace, museums, and riverfront dining.',
                'status' => 'active',
            ],
            [
                'name' => 'Preah Sihanouk',
                'khmer_name' => 'ព្រះសីហនុ',
                'capital' => 'Sihanoukville',
                'image' => 'images/seeder/provinces/preah-sihanouk.jpg',
                'description' => 'Cambodia\'s premier coastal gateway known for white-sand beaches and tropical islands such as Koh Rong and Koh Rong Samloem.',
                'status' => 'active',
            ],
            [
                'name' => 'Preah Vihear',
                'khmer_name' => 'ព្រះវិហារ',
                'capital' => 'Preah Vihear',
                'image' => 'images/seeder/provinces/preah-vihear.jpg',
                'description' => 'A northern province famous for the dramatic cliff-top UNESCO World Heritage Preah Vihear Temple and the ancient Koh Ker pyramid.',
                'status' => 'active',
            ],
            [
                'name' => 'Prey Veng',
                'khmer_name' => 'ព្រៃវែង',
                'capital' => 'Prey Veng',
                'image' => 'images/seeder/provinces/prey-veng.jpg',
                'description' => 'A fertile Mekong plains province in southeastern Cambodia known for Ba Phnom\'s historic hill sanctuary and peaceful rural wetlands.',
                'status' => 'active',
            ],
            [
                'name' => 'Pursat',
                'khmer_name' => 'ពោធិ៍សាត់',
                'capital' => 'Pursat',
                'image' => 'images/seeder/provinces/pursat.jpg',
                'description' => 'Stretching from the Tonle Sap Lake to the Cardamom Mountains, Pursat is famed for marble carving and the Kampong Luong floating village.',
                'status' => 'active',
            ],
            [
                'name' => 'Ratanakiri',
                'khmer_name' => 'រតនគិរី',
                'capital' => 'Banlung',
                'image' => 'images/seeder/provinces/ratanakiri.jpg',
                'description' => 'A remote northeastern province famed for its volcanic crater lake Yeak Laom, red-earth roads, jungles, and ethnic minority villages.',
                'status' => 'active',
            ],
            [
                'name' => 'Siem Reap',
                'khmer_name' => 'សៀមរាប',
                'capital' => 'Siem Reap',
                'image' => 'images/seeder/provinces/siem-reap.jpg',
                'description' => 'Home to the world-famous Angkor Archaeological Park, ancient Khmer temples, vibrant night markets, and rich cultural heritage.',
                'status' => 'active',
            ],
            [
                'name' => 'Stung Treng',
                'khmer_name' => 'ស្ទឹងត្រែង',
                'capital' => 'Stung Treng',
                'image' => 'images/seeder/provinces/stung-treng.jpg',
                'description' => 'A lush northeastern river province where the Sekong meets the Mekong, offering Ramsar wetlands, kayaking, and Sopheakmit Waterfall.',
                'status' => 'active',
            ],
            [
                'name' => 'Svay Rieng',
                'khmer_name' => 'ស្វាយរៀង',
                'capital' => 'Svay Rieng',
                'image' => 'images/seeder/provinces/svay-rieng.jpg',
                'description' => 'An eastern lowland province bordering Vietnam, offering tranquil riverside scenery, local markets, and traditional Khmer pagodas.',
                'status' => 'active',
            ],
            [
                'name' => 'Takeo',
                'khmer_name' => 'តាកែវ',
                'capital' => 'Takeo',
                'image' => 'images/seeder/provinces/takeo.jpg',
                'description' => 'Often called the cradle of Khmer civilization, Takeo features hilltop Phnom Chisor Temple, Angkor Borei, and traditional silk weaving.',
                'status' => 'active',
            ],
            [
                'name' => 'Tbong Khmum',
                'khmer_name' => 'ត្បូងឃ្មុំ',
                'capital' => 'Suong',
                'image' => 'images/seeder/provinces/tboung-khmum.jpg',
                'description' => 'Cambodia\'s youngest province east of the Mekong River, known for rubber plantations, ancient temple ruins, and lush countryside.',
                'status' => 'active',
            ],
        ];

        foreach ($provinces as $province) {
            Province::updateOrCreate(
                ['name' => $province['name']],
                $province
            );
        }
    }
}
