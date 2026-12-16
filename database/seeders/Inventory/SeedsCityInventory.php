<?php

namespace Database\Seeders\Inventory;

use App\Models\City;
use App\Models\Country;
use App\Models\Property;
use App\Models\Room;
use App\Models\RoomConfiguration;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;

trait SeedsCityInventory
{
    protected function seedCityHotels(string $stateName, string $cityName, array $hotels): void
    {
        $fallbackHotelAdmin = User::where('email', 'raj@123')->first()
            ?? User::where('role', 'hotel_admin')->first();

        $india = Country::where('code', 'IN')->first();
        $state = $india
            ? State::where('country_id', $india->id)->where('name', $stateName)->first()
            : null;
        $city = $state
            ? City::where('state_id', $state->id)->where('name', $cityName)->first()
            : null;

        if (!$fallbackHotelAdmin || !$india || !$state || !$city) {
            return;
        }

        foreach ($hotels as $hotelData) {
            $hotelAdmin = null;
            if (!empty($hotelData['email']) || !empty($hotelData['phone'])) {
                $hotelAdmin = User::where(function ($q) use ($hotelData) {
                    if (!empty($hotelData['email'])) {
                        $q->where('email', $hotelData['email']);
                    }
                    if (!empty($hotelData['phone'])) {
                        $q->orWhere('phone', $hotelData['phone']);
                    }
                })->first();

                if (!$hotelAdmin) {
                    $hotelAdmin = User::create([
                        'name' => $hotelData['name'] . ' Admin',
                        'email' => $hotelData['email'] ?? strtolower(preg_replace('/\s+/', '', $hotelData['name'])) . '@hotel.local',
                        'phone' => $hotelData['phone'] ?? null,
                        'password' => bcrypt('secret123'),
                        'role' => 'hotel_admin',
                    ]);
                }
            }

            $ownerId = $hotelAdmin?->id ?? $fallbackHotelAdmin->id;

            $property = Property::updateOrCreate(
                [
                    'name' => $hotelData['name'],
                    'city_id' => $city->id,
                ],
                [
                    'hotel_admin_id' => $ownerId,
                    'country_id' => $india->id,
                    'state_id' => $state->id,
                    'type' => $hotelData['type'] ?? 'hotel',
                    'star_rating' => $hotelData['star_rating'] ?? null,
                    'address' => $hotelData['address'] ?? null,
                    'email' => $hotelData['email'] ?? null,
                    'phone' => $hotelData['phone'] ?? null,
                    'status' => 'active',
                ]
            );

            foreach ($hotelData['room_types'] as $rtData) {
                $roomType = RoomType::updateOrCreate(
                    [
                        'property_id' => $property->id,
                        'name' => $rtData['name'],
                    ],
                    [
                        'type' => $rtData['type'] ?? $rtData['name'],
                        'bedroom' => $rtData['bedroom'] ?? 1,
                        'max_adults' => $rtData['max_adults'] ?? 2,
                        'max_children' => $rtData['max_children'] ?? 2,
                        'max_occupancy' => $rtData['max_occupancy'] ?? 4,
                        'description' => $rtData['description'] ?? null,
                        'base_price' => $rtData['base_price'],
                        'on_season_rate' => $rtData['on_season_rate'] ?? null,
                        'agent_discount_type' => $rtData['agent_discount_type'] ?? null,
                        'agent_discount_value' => $rtData['agent_discount_value'] ?? null,
                        'status' => 'active',
                    ]
                );

                foreach ($rtData['configurations'] ?? [] as $cfg) {
                    RoomConfiguration::updateOrCreate(
                        [
                            'room_type_id' => $roomType->id,
                            'type' => $cfg['type'],
                            'name' => $cfg['name'],
                        ],
                        [
                            'meal_code' => $cfg['meal_code'] ?? null,
                            'description' => $cfg['description'] ?? null,
                            'extra_price' => $cfg['extra_price'] ?? 0,
                            'on_season_price' => $cfg['on_season_price'] ?? ($cfg['extra_price'] ?? null),
                            'status' => 'active',
                        ]
                    );
                }

                foreach ($rtData['rooms'] ?? [] as $roomNo) {
                    Room::firstOrCreate(
                        [
                            'room_type_id' => $roomType->id,
                            'room_no' => $roomNo,
                        ],
                        [
                            'status' => 'active',
                        ]
                    );
                }
            }
        }
    }
}
