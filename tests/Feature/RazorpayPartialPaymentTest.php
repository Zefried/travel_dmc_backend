<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\Property;
use App\Models\Proposal;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayPartialPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function setupFixture(): array
    {
        config()->set('services.razorpay.key', 'rzp_test_key123');
        config()->set('services.razorpay.secret', 'rzp_test_secret123');
        config()->set('services.razorpay.webhook_secret', 'whsec_test_123');

        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin@test.local',
            'phone' => '9999999999',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $agent = User::create([
            'name' => 'Hari Agent',
            'email' => 'agent@test.local',
            'phone' => '8888888888',
            'password' => bcrypt('secret123'),
            'role' => 'agent',
        ]);

        $otherAgent = User::create([
            'name' => 'Other Agent',
            'email' => 'other@test.local',
            'phone' => '6666666666',
            'password' => bcrypt('secret123'),
            'role' => 'agent',
        ]);

        $hotelAdmin = User::create([
            'name' => 'Rituraj Owner',
            'email' => 'hotel@test.local',
            'phone' => '7777777777',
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
            'max_occupancy' => 2,
            'base_price' => 3000,
            'status' => 'active',
        ]);

        $room101 = Room::create(['room_type_id' => $roomType->id, 'room_no' => '101', 'status' => 'active']);

        PaymentSetting::create([
            'partial_payment_enabled' => true,
            'partial_payment_percent' => 30.00,
        ]);

        $proposal = Proposal::create([
            'user_id' => $agent->id,
            'reference_code' => 'PROP-RZP001',
            'title' => 'Trip to Guwahati',
            'customer_name' => 'Rahul Sharma',
            'customer_type' => 'Referred',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(8)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'total_nights' => 3,
            'net_price' => 10000,
            'gross_price' => 10500,
            'total_price' => 10500,
            'per_adult_price' => 5250,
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
            'status' => 'draft',
        ]);

        return compact('admin', 'agent', 'otherAgent', 'hotelAdmin', 'room101', 'proposal');
    }

    public function test_agent_partial_payment_idempotency_ownership_and_server_verification(): void
    {
        extract($this->setupFixture());

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_test_999',
                'amount' => 315000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_test_111' => Http::response([
                'id' => 'pay_test_111',
                'order_id' => 'order_test_999',
                'amount' => 315000,
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_wrong_amt' => Http::response([
                'id' => 'pay_wrong_amt',
                'order_id' => 'order_test_999',
                'amount' => 10000,
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
        ]);

        // 1. Create Order (30% of 10,500 = 3,150 INR = 315,000 paise)
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/create-order', [
                'proposal_id' => $proposal->id,
                'payment_mode' => 'gross',
                'payment_plan' => 'partial',
                'travelers' => [['title' => 'Mr', 'first_name' => 'Rahul', 'last_name' => 'Sharma']],
                'contact_info' => ['email' => 'rahul@example.com', 'phone' => '9876543210', 'city' => 'Guwahati'],
            ])
            ->assertStatus(201);

        // 2. Unauthorized user cannot verify another agent's payment -> 403
        $validSig = hash_hmac('sha256', 'order_test_999|pay_test_111', 'rzp_test_secret123');
        $this->actingAs($otherAgent, 'sanctum')
            ->postJson('/api/razorpay/verify-payment', [
                'razorpay_order_id' => 'order_test_999',
                'razorpay_payment_id' => 'pay_test_111',
                'razorpay_signature' => $validSig,
            ])
            ->assertStatus(403);

        // 3. Invalid signature -> 422 AND payment stays 'created' (never corrupted to 'failed')
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/verify-payment', [
                'razorpay_order_id' => 'order_test_999',
                'razorpay_payment_id' => 'pay_test_111',
                'razorpay_signature' => 'bad_sig',
            ])
            ->assertStatus(422);
        $this->assertDatabaseHas('payments', ['razorpay_order_id' => 'order_test_999', 'status' => 'created']);

        // 4. Server-side amount mismatch -> 422
        $wrongAmtSig = hash_hmac('sha256', 'order_test_999|pay_wrong_amt', 'rzp_test_secret123');
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/verify-payment', [
                'razorpay_order_id' => 'order_test_999',
                'razorpay_payment_id' => 'pay_wrong_amt',
                'razorpay_signature' => $wrongAmtSig,
            ])
            ->assertStatus(422);

        // 5. Valid verification -> 200, booking + followup + room + notifications
        $verifyRes = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/verify-payment', [
                'razorpay_order_id' => 'order_test_999',
                'razorpay_payment_id' => 'pay_test_111',
                'razorpay_signature' => $validSig,
                'proposal_id' => $proposal->id,
            ]);

        $verifyRes->assertStatus(200);
        $this->assertEquals(3150, (float) $verifyRes->json('data.paid_amount'));
        $this->assertEquals(7350, (float) $verifyRes->json('data.remaining_amount'));

        $this->assertDatabaseHas('room_busy_schedules', ['room_id' => $room101->id, 'reason' => 'Booking']);
        $this->assertCount(1, $agent->fresh()->unreadNotifications);
        $this->assertCount(1, $admin->fresh()->unreadNotifications);
        $this->assertCount(1, $hotelAdmin->fresh()->unreadNotifications);

        // 6. Duplicate verification & invalid signature AFTER paid -> idempotent, zero extra bookings/notifications, status remains 'paid'
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/verify-payment', [
                'razorpay_order_id' => 'order_test_999',
                'razorpay_payment_id' => 'pay_test_111',
                'razorpay_signature' => $validSig,
            ])
            ->assertStatus(200);

        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/verify-payment', [
                'razorpay_order_id' => 'order_test_999',
                'razorpay_payment_id' => 'pay_test_111',
                'razorpay_signature' => 'tampered_sig',
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('payments', ['razorpay_order_id' => 'order_test_999', 'status' => 'paid']);
        $this->assertDatabaseCount('proposal_bookings', 1);
        $this->assertDatabaseCount('payment_followups', 1);
        $this->assertCount(1, $agent->fresh()->unreadNotifications);

        // 7. Second booking attempt for the same dates when Room #101 is already booked -> 409 Conflict
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/razorpay/create-order', [
                'proposal_id' => $proposal->id,
                'payment_mode' => 'gross',
                'payment_plan' => 'full',
                'travelers' => [['title' => 'Mr', 'first_name' => 'Amit', 'last_name' => 'Das']],
                'contact_info' => ['email' => 'amit@example.com', 'phone' => '9876543211', 'city' => 'Guwahati'],
            ])
            ->assertStatus(409);
    }

    public function test_razorpay_webhook_captured_and_failed_with_signature_verification(): void
    {
        extract($this->setupFixture());

        $payment = Payment::create([
            'user_id' => $agent->id,
            'proposal_id' => $proposal->id,
            'razorpay_order_id' => 'order_wh_full',
            'amount' => 10000,
            'currency' => 'INR',
            'payment_mode' => 'net',
            'payment_plan' => 'full',
            'status' => 'created',
            'meta' => [
                'travelers' => [['title' => 'Mr', 'first_name' => 'Rahul', 'last_name' => 'Sharma']],
                'contact_info' => ['email' => 'rahul@example.com', 'phone' => '9876543210', 'city' => 'Guwahati'],
            ],
        ]);

        $capturedPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_wh_100',
                        'order_id' => 'order_wh_full',
                        'amount' => 1000000,
                        'currency' => 'INR',
                        'status' => 'captured',
                    ],
                ],
            ],
        ]);

        // Bad webhook signature -> 400
        $this->call('POST', '/api/razorpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'invalid',
        ], $capturedPayload)->assertStatus(400);

        // Valid webhook signature -> 200, full booking confirmed, 0 followups
        $sig = hash_hmac('sha256', $capturedPayload, 'whsec_test_123');
        $this->call('POST', '/api/razorpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
        ], $capturedPayload)->assertStatus(200);

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'paid', 'razorpay_payment_id' => 'pay_wh_100']);
        $this->assertDatabaseHas('proposal_bookings', ['proposal_id' => $proposal->id, 'paid_amount' => 10000, 'remaining_amount' => 0, 'status' => 'confirmed']);
        $this->assertDatabaseCount('payment_followups', 0);

        // payment.failed webhook on an already paid payment does NOT overwrite 'paid'
        $failedPayload = json_encode([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_wh_100', 'order_id' => 'order_wh_full']]],
        ]);
        $failSig = hash_hmac('sha256', $failedPayload, 'whsec_test_123');
        $this->call('POST', '/api/razorpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $failSig,
        ], $failedPayload)->assertStatus(200);

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'paid']);
    }
}
