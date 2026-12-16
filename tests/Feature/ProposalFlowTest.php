<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityTransfer;
use App\Models\City;
use App\Models\Country;
use App\Models\Property;
use App\Models\RoomConfiguration;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_city_catalog_and_proposal_crud_flow(): void
    {
        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin@test.local',
            'phone' => '9999999999',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $hotelAdmin = User::create([
            'name' => 'Hotel Owner',
            'email' => 'hotel@test.local',
            'phone' => '8888888888',
            'password' => bcrypt('secret123'),
            'role' => 'hotel_admin',
        ]);

        $country = Country::create(['name' => 'India', 'code' => 'IN', 'status' => 'active']);
        $state = State::create(['country_id' => $country->id, 'name' => 'Assam', 'code' => 'AS', 'status' => 'active']);
        $city = City::create(['state_id' => $state->id, 'name' => 'Guwahati', 'status' => 'active']);

        $property = Property::create([
            'hotel_admin_id' => $hotelAdmin->id,
            'name' => 'Hotel Rituraj',
            'type' => 'hotel',
            'star_rating' => 3,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'status' => 'active',
        ]);

        $roomType = RoomType::create([
            'property_id' => $property->id,
            'name' => 'Deluxe Room',
            'type' => 'Deluxe',
            'max_adults' => 2,
            'max_children' => 1,
            'max_occupancy' => 3,
            'base_price' => 3000,
            'on_season_rate' => 4000,
            'status' => 'active',
        ]);

        RoomConfiguration::create([
            'room_type_id' => $roomType->id,
            'type' => 'meal',
            'name' => 'CP (Breakfast)',
            'meal_code' => 'CP',
            'extra_price' => 400,
            'status' => 'active',
        ]);

        $activity = Activity::create([
            'country_id' => $country->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'name' => 'Brahmaputra Sunset Cruise',
            'category' => 'Cruise',
            'duration' => 2,
            'duration_unit' => 'hours',
            'start_time' => '17:00',
            'end_time' => '19:00',
            'base_price' => 1200,
            'status' => 'active',
        ]);

        ActivityTransfer::create([
            'activity_id' => $activity->id,
            'name' => 'Private Sedan Pickup',
            'transfer_type' => 'private',
            'transfer_duration' => 30,
            'transfer_duration_unit' => 'minutes',
            'transfer_price' => 1000,
            'pickup_type' => 'hotel_pickup',
            'status' => 'active',
        ]);

        // 1. Fetch city catalog
        $catRes = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/proposals/city-catalog?city_id={$city->id}");
        $catRes->assertStatus(200);
        $this->assertEquals('Hotel Rituraj', $catRes->json('data.hotels.0.name'));
        $this->assertEquals('Deluxe Room', $catRes->json('data.hotels.0.room_types.0.name'));
        $this->assertEquals('Brahmaputra Sunset Cruise', $catRes->json('data.activities.0.name'));

        // 2. Save proposal
        $saveRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/proposals', [
                'title' => '3N Guwahati Getaway',
                'start_date' => now()->addDays(5)->toDateString(),
                'end_date' => now()->addDays(8)->toDateString(),
                'adults' => 2,
                'children' => 0,
                'total_nights' => 3,
                'total_price' => 13600,
                'per_adult_price' => 6800,
                'payload' => [
                    'stops' => [
                        [
                            'uid' => 'stop-1',
                            'cityId' => $city->id,
                            'cityName' => 'Guwahati',
                            'nights' => 3,
                            'hotelId' => $property->id,
                            'roomTypeId' => $roomType->id,
                        ],
                    ],
                ],
            ]);
        $saveRes->assertStatus(201);
        $proposalId = $saveRes->json('data.id');

        // 3. List & delete
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/proposals')
            ->assertStatus(200)
            ->assertJsonFragment(['title' => '3N Guwahati Getaway']);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/proposals/{$proposalId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('proposals', ['id' => $proposalId]);
    }
}
