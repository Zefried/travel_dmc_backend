<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\PaymentSetting;
use App\Models\Property;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerRoleFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_register_creates_user_role_with_password(): void
    {
        $res = $this->postJson('/api/register', [
            'name' => 'Asha Customer',
            'email' => 'asha@example.com',
            'phone' => '9876543210',
            'password' => 'secret123',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.user.role', 'user');

        $this->assertNotEmpty($res->json('data.token'));
    }

    public function test_register_with_agent_role_creates_agent(): void
    {
        $res = $this->postJson('/api/register', [
            'name' => 'Ravi Agent',
            'email' => 'ravi@agency.com',
            'phone' => '9876543211',
            'password' => 'secret123',
            'role' => 'agent',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.user.role', 'agent');
    }

    private function createActiveStop(): array
    {
        $country = Country::create(['name' => 'India', 'code' => 'IN']);
        $state = State::create(['country_id' => $country->id, 'name' => 'Meghalaya']);
        $city = City::create(['state_id' => $state->id, 'name' => 'Shillong']);
        $hotelAdmin = User::factory()->create(['role' => 'hotel_admin']);

        $property = Property::create([
            'name' => 'Test Resort',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'hotel_admin_id' => $hotelAdmin->id,
            'type' => 'hotel',
            'star_rating' => 4,
            'phone' => '9999990001',
            'email' => 'resort@example.com',
            'address' => 'Shillong',
            'status' => 'active',
        ]);

        $roomType = RoomType::create([
            'property_id' => $property->id,
            'name' => 'Deluxe Room',
            'type' => 'deluxe',
            'max_adults' => 2,
            'max_occupancy' => 2,
            'status' => 'active',
        ]);

        return [
            'uid' => 's1',
            'cityName' => $city->name,
            'hotelId' => $property->id,
            'roomTypeId' => $roomType->id,
            'nights' => 2,
        ];
    }

    public function test_customer_proposal_forces_zero_markup_and_blocks_update_markup(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        Sanctum::actingAs($user);
        $stop = $this->createActiveStop();

        $createRes = $this->postJson('/api/proposals', [
            'title' => 'Meghalaya Getaway',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'adults' => 2,
            'children' => 0,
            'total_nights' => 2,
            'total_price' => 10000,
            'markup_type' => 'percentage',
            'markup_value' => 20,
            'payload' => [
                'stops' => [$stop],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.markup_type', 'flat')
            ->assertJsonPath('data.markup_value', '0.00')
            ->assertJsonPath('data.net_price', '10000.00')
            ->assertJsonPath('data.gross_price', '10000.00');

        $proposalId = $createRes->json('data.id');

        $patchRes = $this->patchJson("/api/proposals/{$proposalId}/markup", [
            'markup_type' => 'percentage',
            'markup_value' => 15,
        ]);

        $patchRes->assertStatus(403);
    }

    public function test_customer_partial_payment_forces_net_and_dashboard_loads(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_key',
            'services.razorpay.secret' => 'rzp_test_secret',
        ]);

        PaymentSetting::create([
            'partial_payment_enabled' => true,
            'partial_payment_percent' => 30,
        ]);

        $user = User::factory()->create(['role' => 'user']);
        Sanctum::actingAs($user);
        $stop = $this->createActiveStop();

        $proposal = \App\Models\Proposal::create([
            'user_id' => $user->id,
            'reference_code' => 'PROP-CUST01',
            'title' => 'Assam Trip',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'adults' => 2,
            'children' => 0,
            'total_nights' => 2,
            'net_price' => 10000,
            'gross_price' => 12000,
            'total_price' => 12000,
            'per_adult_price' => 6000,
            'markup_type' => 'flat',
            'markup_value' => 0,
            'status' => 'draft',
            'payload' => [
                'stops' => [$stop],
            ],
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_cust_123'], 200),
        ]);

        $orderRes = $this->postJson('/api/razorpay/create-order', [
            'proposal_id' => $proposal->id,
            'payment_mode' => 'gross',
            'payment_plan' => 'partial',
            'travelers' => [
                ['title' => 'Ms', 'first_name' => 'Asha', 'last_name' => 'Roy'],
            ],
            'contact_info' => [
                'email' => 'asha@example.com',
                'phone' => '9876543210',
                'city' => 'Guwahati',
            ],
        ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('data.amount', 3000)
            ->assertJsonPath('data.amount_paise', 300000);

        $this->assertDatabaseHas('payments', [
            'razorpay_order_id' => 'order_cust_123',
            'payment_mode' => 'net',
            'payment_plan' => 'partial',
        ]);

        $this->getJson('/api/agent/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.summary.markup_earnings', 0);

        $this->getJson('/api/bookings')->assertStatus(200);
    }
}
