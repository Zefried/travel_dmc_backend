<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\City;
use App\Models\Country;
use App\Models\PaymentFollowup;
use App\Models\Property;
use App\Models\Proposal;
use App\Models\ProposalBooking;
use App\Models\Room;
use App\Models\RoomBusySchedule;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_bookings_role_scoping_and_admin_payment_failed_releases_rooms(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'a@t.local', 'phone' => '9999999999', 'password' => bcrypt('secret123'), 'role' => 'admin']);
        $agent = User::create(['name' => 'Agent', 'email' => 'ag@t.local', 'phone' => '8888888888', 'password' => bcrypt('secret123'), 'role' => 'agent']);
        $hotelAdmin = User::create(['name' => 'Hotel', 'email' => 'h@t.local', 'phone' => '7777777777', 'password' => bcrypt('secret123'), 'role' => 'hotel_admin']);

        $c = Country::create(['name' => 'India', 'code' => 'IN', 'status' => 'active']);
        $s = State::create(['country_id' => $c->id, 'name' => 'Assam', 'code' => 'AS', 'status' => 'active']);
        $city = City::create(['state_id' => $s->id, 'name' => 'Guwahati', 'status' => 'active']);

        $prop = Property::create(['hotel_admin_id' => $hotelAdmin->id, 'name' => 'Hotel Rituraj', 'type' => 'hotel', 'star_rating' => 3, 'country_id' => $c->id, 'state_id' => $s->id, 'city_id' => $city->id, 'status' => 'active']);
        $rt = RoomType::create(['property_id' => $prop->id, 'name' => 'Deluxe', 'type' => 'Deluxe', 'max_adults' => 2, 'max_children' => 1, 'max_occupancy' => 2, 'base_price' => 3000, 'status' => 'active']);
        $room = Room::create(['room_type_id' => $rt->id, 'room_no' => '101', 'status' => 'active']);

        $proposal = Proposal::create([
            'user_id' => $agent->id,
            'reference_code' => 'PROP-BK1',
            'title' => 'Trip to Guwahati',
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'total_nights' => 3,
            'net_price' => 9000,
            'gross_price' => 9000,
            'total_price' => 9000,
            'per_adult_price' => 4500,
            'payload' => ['stops' => [['uid' => 's1', 'cityId' => $city->id, 'cityName' => 'Guwahati', 'hotelName' => 'Hotel Rituraj', 'nights' => 3, 'hotelId' => $prop->id, 'roomTypeId' => $rt->id]]],
            'status' => 'confirmed',
        ]);

        $pb = ProposalBooking::create([
            'booking_reference' => 'BK-TEST123',
            'proposal_id' => $proposal->id,
            'agent_id' => $agent->id,
            'payment_mode' => 'net',
            'payment_plan' => 'partial',
            'net_amount' => 9000,
            'markup_amount' => 0,
            'gross_amount' => 9000,
            'paid_amount' => 2700,
            'remaining_amount' => 6300,
            'travelers' => [['title' => 'Mr', 'first_name' => 'Rahul', 'last_name' => 'Sharma']],
            'special_occasion' => 'None',
            'contact_info' => ['email' => 'r@e.com', 'phone' => '999', 'city' => 'Guwahati'],
            'status' => 'partially_paid',
        ]);

        $b = Booking::create(['booking_reference' => 'BK-TEST123-S1', 'check_in' => $proposal->start_date, 'check_out' => $proposal->end_date, 'adults' => 2, 'children' => 0, 'status' => 'confirmed', 'total_amount' => 2700]);
        $b->rooms()->attach([$room->id]);

        RoomBusySchedule::create(['room_id' => $room->id, 'hotel_admin_id' => $hotelAdmin->id, 'start_date' => $proposal->start_date, 'end_date' => $proposal->end_date, 'reason' => 'Booking', 'note' => 'Booked via BK-TEST123']);
        PaymentFollowup::create(['proposal_booking_id' => $pb->id, 'proposal_id' => $proposal->id, 'agent_id' => $agent->id, 'total_amount' => 9000, 'paid_amount' => 2700, 'remaining_amount' => 6300, 'status' => 'pending']);

        // Hotel Admin can view their hotel's booking & room_no 101, but gets 403 on status change
        $this->actingAs($hotelAdmin, 'sanctum')
            ->getJson('/api/bookings')
            ->assertStatus(200)
            ->assertJsonFragment(['booking_reference' => 'BK-TEST123'])
            ->assertJsonFragment(['101']);

        $this->actingAs($hotelAdmin, 'sanctum')
            ->patchJson("/api/admin/bookings/{$pb->id}/status", ['status' => 'cancelled'])
            ->assertStatus(403);

        // Admin marks payment_failed -> releases RoomBusySchedule & cancels PaymentFollowup
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/bookings/{$pb->id}/status", ['status' => 'payment_failed'])
            ->assertStatus(200);

        $this->assertDatabaseHas('proposal_bookings', ['id' => $pb->id, 'status' => 'payment_failed']);
        $this->assertDatabaseHas('bookings', ['id' => $b->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('payment_followups', ['proposal_booking_id' => $pb->id, 'status' => 'cancelled']);
        $this->assertDatabaseMissing('room_busy_schedules', ['room_id' => $room->id, 'reason' => 'Booking']);

        // Re-marking payment_failed returns 422
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/bookings/{$pb->id}/status", ['status' => 'payment_failed'])
            ->assertStatus(422);
    }
}
