<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkActivityStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_activity_stream_creates_activities_and_transfers_atomically(): void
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
            'activities' => [
                [
                    'name' => 'Brahmaputra Sunset Cruise',
                    'category' => 'Cruise',
                    'description' => '2-hour evening river cruise with snacks & folk music',
                    'duration' => 2,
                    'duration_unit' => 'hours',
                    'start_time' => '17:00',
                    'end_time' => '19:00',
                    'base_price' => 1200,
                    'transfers' => [
                        [
                            'name' => 'Shared Ghat Transfer',
                            'transfer_type' => 'shared',
                            'transfer_duration' => 30,
                            'transfer_duration_unit' => 'minutes',
                            'transfer_price' => 350,
                            'pickup_type' => 'meeting_point',
                            'pickup_description' => 'Pickup from Paltan Bazaar point',
                        ],
                        [
                            'name' => 'Private Sedan Hotel Pickup',
                            'transfer_type' => 'private',
                            'transfer_duration' => 30,
                            'transfer_duration_unit' => 'minutes',
                            'transfer_price' => 1200,
                            'pickup_type' => 'hotel_pickup',
                            'pickup_description' => 'Direct hotel lobby pickup & drop',
                        ],
                    ],
                ],
                [
                    'name' => 'Kamakhya Temple Guided Darshan',
                    'category' => 'Cultural',
                    'description' => 'Morning guided temple visit with Nilachal Hill viewpoint',
                    'duration' => 3,
                    'duration_unit' => 'hours',
                    'start_time' => '08:00',
                    'end_time' => '11:00',
                    'base_price' => 800,
                    'transfers' => [
                        [
                            'name' => 'Private Cab Transfer',
                            'transfer_type' => 'private',
                            'transfer_duration' => 40,
                            'transfer_duration_unit' => 'minutes',
                            'transfer_price' => 1000,
                            'pickup_type' => 'hotel_pickup',
                            'pickup_description' => 'Hotel pickup & drop',
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/activity/bulk-stream', $payload);

        $response->assertStatus(200);
        $streamed = $response->streamedContent();

        $this->assertStringContainsString('Bulk import complete! 2 activity(s) & 3 transfer(s) saved.', $streamed);
        $this->assertDatabaseHas('activities', ['name' => 'Brahmaputra Sunset Cruise', 'city_id' => $city->id, 'base_price' => 1200]);
        $this->assertDatabaseHas('activities', ['name' => 'Kamakhya Temple Guided Darshan', 'city_id' => $city->id, 'base_price' => 800]);
        $this->assertDatabaseHas('activity_transfers', ['name' => 'Shared Ghat Transfer', 'transfer_type' => 'shared', 'transfer_price' => 350]);
        $this->assertDatabaseHas('activity_transfers', ['name' => 'Private Sedan Hotel Pickup', 'transfer_type' => 'private', 'transfer_price' => 1200]);
    }
}
