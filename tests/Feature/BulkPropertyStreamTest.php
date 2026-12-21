<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Property;
use App\Models\RoomConfiguration;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BulkPropertyStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_property_stream_creates_hotel_admins_with_secret123_and_seasonal_rates(): void
    {
        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin@test.local',
            'phone' => '9999999999',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $country = Country::create(['name' => 'India', 'code' => 'IN', 'status' => 'active']);
        $state = State::create(['country_id' => $country->id, 'name' => 'Assam', 'code' => 'AS', 'status' => 'active']);
        $city = City::create(['state_id' => $state->id, 'name' => 'Guwahati', 'status' => 'active']);

        $payload = [
            'country_id' => $country->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'hotels' => [
                [
                    'name' => 'Yellow Queen',
                    'type' => 'hotel',
                    'star_rating' => 3,
                    'phone' => '84869 03159',
                    'email' => 'NIL',
                    'address' => 'VIP Rd, Six Mile, Guwahati',
                    'room_types' => [
                        [
                            'name' => 'Deluxe Twin (1P,2P)',
                            'type' => 'Deluxe Twin',
                            'max_adults' => 2,
                            'max_children' => 2,
                            'base_price' => 2800,
                            'on_season_rate' => 3000,
                            'configurations' => [
                                ['type' => 'meal', 'name' => 'Continental Plan (CP)', 'meal_code' => 'CP', 'extra_price' => 0, 'on_season_price' => 0],
                                ['type' => 'bed', 'name' => 'Extra Bed (Adult)', 'extra_price' => 500, 'on_season_price' => 500],
                            ],
                        ],
                    ],
                ],
                [
                    'name' => 'The Ornate',
                    'type' => 'hotel',
                    'star_rating' => 3,
                    'phone' => '90855 66666',
                    'email' => 'reservationstheornatehotel@gmail.com',
                    'address' => 'Ulubari, Guwahati',
                    'room_types' => [
                        [
                            'name' => 'Luxury Room (1P,2P)',
                            'type' => 'Luxury Room',
                            'max_adults' => 2,
                            'max_children' => 2,
                            'base_price' => 4500,
                            'on_season_rate' => 4500,
                            'configurations' => [
                                ['type' => 'bed', 'name' => 'Extra Bed (Adult)', 'extra_price' => 1200, 'on_season_price' => 1000],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/hotel/properties/bulk-stream', $payload);

        $response->assertStatus(200);
        $streamedContent = $response->streamedContent();

        $this->assertStringContainsString('Bulk import complete! 2 hotel(s) & 2 room type(s) saved.', $streamedContent);

        $ornateAdmin = User::where('email', 'reservationstheornatehotel@gmail.com')->first();
        $this->assertNotNull($ornateAdmin);
        $this->assertSame('hotel_admin', $ornateAdmin->role);
        $this->assertTrue(Hash::check('secret123', $ornateAdmin->password));

        $yellowQueenAdmin = User::where('email', 'yellowqueen@hotel.local')->first();
        $this->assertNotNull($yellowQueenAdmin);
        $this->assertTrue(Hash::check('secret123', $yellowQueenAdmin->password));

        $this->assertDatabaseHas('properties', ['name' => 'Yellow Queen', 'city_id' => $city->id]);
        $this->assertDatabaseHas('room_types', ['name' => 'Deluxe Twin (1P,2P)', 'base_price' => 2800, 'on_season_rate' => 3000]);
        $this->assertDatabaseHas('room_configurations', ['name' => 'Extra Bed (Adult)', 'extra_price' => 1200, 'on_season_price' => 1000]);

        // Two properties in the same hotel group sharing the exact same phone & email succeed
        $sharedRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/hotel/properties/bulk-stream', [
                'country_id' => $country->id,
                'state_id' => $state->id,
                'city_id' => $city->id,
                'hotels' => [
                    ['name' => 'Polo Towers', 'type' => 'hotel', 'star_rating' => 5, 'phone' => '99 8670 2889', 'email' => 'sales@hotelpolotowers.com', 'room_types' => []],
                    ['name' => 'Polo Orchid Resort', 'type' => 'hotel', 'star_rating' => 5, 'phone' => '99 8670 2889', 'email' => 'sales@hotelpolotowers.com', 'room_types' => []],
                ],
            ]);
        $sharedRes->assertStatus(200);
        $this->assertStringContainsString('Bulk import complete! 2 hotel(s) & 0 room type(s) saved.', $sharedRes->streamedContent());
        $this->assertDatabaseHas('properties', ['name' => 'Polo Towers', 'phone' => '99 8670 2889']);
        $this->assertDatabaseHas('properties', ['name' => 'Polo Orchid Resort', 'phone' => '99 8670 2889']);
    }
}
