<?php

namespace Database\Seeders\Inventory\Data;

use Database\Seeders\Inventory\SeedsCityInventory;
use Illuminate\Database\Seeder;

class GuwahatiCitySeeder extends Seeder
{
    use SeedsCityInventory;

    /**
     * Seed first 2 Guwahati hotels from the rate card using existing schema only.
     */
    public function run(): void
    {
        $hotels = [
            [
                'name' => 'Hotel Rituraj',
                'type' => 'hotel',
                'star_rating' => 2,
                'address' => 'Kedar Rd, Machkhowa, Guwahati, Assam 781001',
                'email' => 'info@hotelrituraj.com',
                'phone' => '361 273 2201',
                'room_types' => [
                    [
                        'name' => 'Deluxe (1P,2P)',
                        'type' => 'Deluxe',
                        'max_adults' => 2,
                        'max_children' => 2,
                        'max_occupancy' => 4,
                        'base_price' => 2250,
                        'on_season_rate' => 2250,
                        'description' => 'Air conditioning, television, Wi-Fi, wardrobe/closet, and private bathroom with shower and toiletries.',
                        'configurations' => [
                            ['type' => 'meal', 'name' => 'Continental Plan (CP)', 'meal_code' => 'CP', 'extra_price' => 0],
                            ['type' => 'meal', 'name' => 'Modified American Plan (MAP)', 'meal_code' => 'MAP', 'extra_price' => 1000],
                            ['type' => 'bed', 'name' => 'Extra Bed (Adult)', 'extra_price' => 600],
                            ['type' => 'bed', 'name' => 'Extra Bed (Child 6-11)', 'extra_price' => 600],
                            ['type' => 'bed', 'name' => 'Child Without Bed (CNB)', 'extra_price' => 200],
                        ],
                        'rooms' => ['101', '102'],
                    ],
                ],
            ],
            [
                'name' => 'Hotel The Kalyaniz',
                'type' => 'hotel',
                'star_rating' => 3,
                'address' => 'Hengrabari Rd, GMC Ward Number 44, Swaraj Nagar, Nayanpur, Guwahati, Assam 781006',
                'email' => 'info@hotelthekalyaniz.com',
                'phone' => '84029 99610',
                'room_types' => [
                    [
                        'name' => 'Deluxe (1P,2P)',
                        'type' => 'Deluxe',
                        'max_adults' => 2,
                        'max_children' => 2,
                        'max_occupancy' => 4,
                        'base_price' => 3500,
                        'on_season_rate' => 3500,
                        'description' => 'Air conditioning, Wi-Fi, TV, telephone, and private bathroom with basic toiletries.',
                        'configurations' => [
                            ['type' => 'meal', 'name' => 'Continental Plan (CP)', 'meal_code' => 'CP', 'extra_price' => 0],
                            ['type' => 'meal', 'name' => 'Modified American Plan (MAP)', 'meal_code' => 'MAP', 'extra_price' => 1000],
                            ['type' => 'bed', 'name' => 'Extra Bed (Adult)', 'extra_price' => 700],
                            ['type' => 'bed', 'name' => 'Extra Bed (Child 6-11)', 'extra_price' => 700],
                            ['type' => 'bed', 'name' => 'Child Without Bed (CNB)', 'extra_price' => 500],
                        ],
                        'rooms' => ['201', '202'],
                    ],
                    [
                        'name' => 'Executive (1P,2P)',
                        'type' => 'Executive',
                        'max_adults' => 2,
                        'max_children' => 2,
                        'max_occupancy' => 4,
                        'base_price' => 7000,
                        'on_season_rate' => 7000,
                        'description' => 'Air conditioning, Wi-Fi, TV, telephone, and private bathroom with basic toiletries.',
                        'configurations' => [
                            ['type' => 'meal', 'name' => 'Continental Plan (CP)', 'meal_code' => 'CP', 'extra_price' => 0],
                            ['type' => 'meal', 'name' => 'Modified American Plan (MAP)', 'meal_code' => 'MAP', 'extra_price' => 1000],
                            ['type' => 'bed', 'name' => 'Extra Bed (Adult)', 'extra_price' => 700],
                            ['type' => 'bed', 'name' => 'Extra Bed (Child 6-11)', 'extra_price' => 700],
                            ['type' => 'bed', 'name' => 'Child Without Bed (CNB)', 'extra_price' => 500],
                        ],
                        'rooms' => ['301', '302'],
                    ],
                ],
            ],
        ];

        $this->seedCityHotels('Assam', 'Guwahati', $hotels);
    }
}
