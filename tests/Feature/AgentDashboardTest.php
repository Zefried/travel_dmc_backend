<?php

namespace Tests\Feature;

use App\Models\PaymentFollowup;
use App\Models\Proposal;
use App\Models\ProposalBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_dashboard_returns_scoped_summary_bookings_and_followups(): void
    {
        $agent = User::create([
            'name' => 'Hari Agent',
            'email' => 'hari@test.local',
            'phone' => '8888888888',
            'password' => bcrypt('secret123'),
            'role' => 'agent',
        ]);

        $hotelAdmin = User::create([
            'name' => 'Hotel Owner',
            'email' => 'hotel@test.local',
            'phone' => '7777777777',
            'password' => bcrypt('secret123'),
            'role' => 'hotel_admin',
        ]);

        $proposal = Proposal::create([
            'user_id' => $agent->id,
            'reference_code' => 'PROP-AG1',
            'title' => 'Trip to Guwahati',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(8)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'total_nights' => 3,
            'net_price' => 10000,
            'gross_price' => 11000,
            'total_price' => 11000,
            'per_adult_price' => 5500,
            'payload' => ['stops' => []],
            'status' => 'confirmed',
        ]);

        $booking = ProposalBooking::create([
            'booking_reference' => 'BK-AG001',
            'proposal_id' => $proposal->id,
            'agent_id' => $agent->id,
            'payment_mode' => 'gross',
            'payment_plan' => 'partial',
            'net_amount' => 10000,
            'markup_amount' => 1000,
            'gross_amount' => 11000,
            'paid_amount' => 3300,
            'remaining_amount' => 7700,
            'travelers' => [['title' => 'Mr', 'first_name' => 'Test', 'last_name' => 'Guest']],
            'special_occasion' => 'None',
            'contact_info' => ['email' => 'g@t.com', 'phone' => '999', 'city' => 'Guwahati'],
            'status' => 'partially_paid',
        ]);

        PaymentFollowup::create([
            'proposal_booking_id' => $booking->id,
            'proposal_id' => $proposal->id,
            'agent_id' => $agent->id,
            'total_amount' => 11000,
            'paid_amount' => 3300,
            'remaining_amount' => 7700,
            'status' => 'pending',
            'history' => [['amount' => 3300, 'note' => 'Initial 30%', 'recorded_by' => 'Hari Agent', 'recorded_at' => now()->toDateTimeString()]],
        ]);

        // Hotel admin is blocked (403)
        $this->actingAs($hotelAdmin, 'sanctum')
            ->getJson('/api/agent/dashboard')
            ->assertStatus(403);

        // Agent receives their summary, booking, and followup
        $res = $this->actingAs($agent, 'sanctum')
            ->getJson('/api/agent/dashboard');

        $res->assertStatus(200);
        $this->assertEquals(7700, (float) $res->json('data.summary.pending_due_amount'));
        $this->assertEquals(1, $res->json('data.summary.total_bookings'));
        $this->assertEquals('BK-AG001', $res->json('data.bookings.0.booking_reference'));
        $this->assertCount(1, $res->json('data.followups.0.history'));
    }
}
