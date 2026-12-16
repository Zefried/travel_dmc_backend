<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Property;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalBookingPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposal_markup_partial_payment_followup_and_mark_paid(): void
    {
        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin@test.local',
            'phone' => '9999999999',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $agent = User::create([
            'name' => 'Travel Agent',
            'email' => 'agent@test.local',
            'phone' => '8888888888',
            'password' => bcrypt('secret123'),
            'role' => 'agent',
        ]);

        // 1. Admin configures global 30% partial payment rule
        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/admin/payment-settings', [
                'partial_payment_enabled' => true,
                'partial_payment_percent' => 30,
            ])
            ->assertStatus(200)
            ->assertJsonFragment(['partial_payment_percent' => '30.00']);

        $hotelAdmin = User::create([
            'name' => 'Hotel Owner',
            'email' => 'hotel@test.local',
            'phone' => '7777777777',
            'password' => bcrypt('secret123'),
            'role' => 'hotel_admin',
        ]);

        $c = Country::create(['name' => 'India', 'code' => 'IN', 'status' => 'active']);
        $s = State::create(['country_id' => $c->id, 'name' => 'Assam', 'code' => 'AS', 'status' => 'active']);
        $city = City::create(['state_id' => $s->id, 'name' => 'Guwahati', 'status' => 'active']);
        $prop = Property::create(['hotel_admin_id' => $hotelAdmin->id, 'name' => 'Hotel Rituraj', 'type' => 'hotel', 'star_rating' => 3, 'country_id' => $c->id, 'state_id' => $s->id, 'city_id' => $city->id, 'status' => 'active']);
        $rt = RoomType::create(['property_id' => $prop->id, 'name' => 'Deluxe', 'type' => 'Deluxe', 'max_adults' => 2, 'max_children' => 1, 'max_occupancy' => 2, 'base_price' => 3000, 'status' => 'active']);

        // 1b. Proposal without hotel/room is rejected with 422
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/proposals', [
                'title' => 'Empty Trip',
                'start_date' => now()->addDays(7)->toDateString(),
                'end_date' => now()->addDays(10)->toDateString(),
                'adults' => 2,
                'total_nights' => 3,
                'total_price' => 0,
                'payload' => ['stops' => []],
            ])
            ->assertStatus(422);

        // 2. Agent creates proposal with 5% markup on Net 10,000 => Gross 10,500
        $saveRes = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/proposals', [
                'title' => 'Trip to Guwahati',
                'customer_name' => 'Rahul Sharma',
                'customer_type' => 'Referred',
                'estimated_booking_date' => now()->addDays(3)->toDateString(),
                'flights_booked' => false,
                'markup_type' => 'percentage',
                'markup_value' => 5,
                'start_date' => now()->addDays(7)->toDateString(),
                'end_date' => now()->addDays(10)->toDateString(),
                'adults' => 2,
                'children' => 0,
                'total_nights' => 3,
                'total_price' => 10000,
                'payload' => [
                    'stops' => [
                        [
                            'uid' => 'stop-1',
                            'cityId' => $city->id,
                            'cityName' => 'Guwahati',
                            'nights' => 3,
                            'hotelId' => $prop->id,
                            'roomTypeId' => $rt->id,
                        ],
                    ],
                ],
            ]);
        $saveRes->assertStatus(201);
        $proposalId = $saveRes->json('data.id');
        $this->assertEquals(10000, (float) $saveRes->json('data.net_price'));
        $this->assertEquals(10500, (float) $saveRes->json('data.gross_price'));

        // 3. Agent books with Pay Gross + 30% Partial Payment => Paid 3150, Remaining 7350 in payment_followups
        $bookRes = $this->actingAs($agent, 'sanctum')
            ->postJson("/api/proposals/{$proposalId}/book", [
                'payment_mode' => 'gross',
                'payment_plan' => 'partial',
                'special_occasion' => 'Honeymoon',
                'travelers' => [
                    ['title' => 'Mr', 'first_name' => 'Rahul', 'last_name' => 'Sharma', 'bed_preference' => 'Double Bed'],
                    ['title' => 'Mrs', 'first_name' => 'Priya', 'last_name' => 'Sharma'],
                ],
                'contact_info' => [
                    'email' => 'rahul@example.com',
                    'phone' => '9876543210',
                    'city' => 'Guwahati',
                ],
            ]);
        $bookRes->assertStatus(201);
        $this->assertEquals(3150, (float) $bookRes->json('data.paid_amount'));
        $this->assertEquals(7350, (float) $bookRes->json('data.remaining_amount'));

        $followupId = $bookRes->json('followup.id');
        $this->assertDatabaseHas('payment_followups', [
            'id' => $followupId,
            'agent_id' => $agent->id,
            'remaining_amount' => 7350,
            'status' => 'pending',
        ]);

        // 4. Admin marks follow-up paid
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/payment-followups/{$followupId}/mark-paid")
            ->assertStatus(200)
            ->assertJsonFragment(['status' => 'paid']);

        $this->assertDatabaseHas('proposal_bookings', [
            'proposal_id' => $proposalId,
            'remaining_amount' => 0,
            'status' => 'confirmed',
        ]);
    }
}
