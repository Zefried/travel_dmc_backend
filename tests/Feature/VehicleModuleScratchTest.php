<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleModuleScratchTest extends TestCase
{
    use RefreshDatabase;

    private function createUsers(): array
    {
        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'main@test.local',
            'phone' => '9999999991',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $vehicleAdmin = User::create([
            'name' => 'Fleet Owner 1',
            'email' => 'fleet1@test.local',
            'phone' => '8888888881',
            'password' => bcrypt('secret123'),
            'role' => 'vehicle_admin',
        ]);

        $otherVehicleAdmin = User::create([
            'name' => 'Fleet Owner 2',
            'email' => 'fleet2@test.local',
            'phone' => '8888888882',
            'password' => bcrypt('secret123'),
            'role' => 'vehicle_admin',
        ]);

        return [$admin, $vehicleAdmin, $otherVehicleAdmin];
    }

    public function test_vehicle_crud_and_authorization_guards(): void
    {
        [$admin, $vehicleAdmin, $otherVehicleAdmin] = $this->createUsers();

        // Non-admin cannot register a vehicle
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->postJson('/api/vehicle', [
                'vehicle_admin_id' => $vehicleAdmin->id,
                'name' => 'Blocked Car',
            ])
            ->assertStatus(403);

        // Main admin creates vehicle
        $createRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/vehicle', [
                'vehicle_admin_id' => $vehicleAdmin->id,
                'type' => 'SUV',
                'name' => 'Innova Crysta',
                'model' => '2024 ZX',
                'registration_no' => 'AS-01-AA-1111',
                'seating_capacity' => 7,
                'color' => 'White',
                'driver_name' => 'Raju',
                'driver_phone' => '9876543210',
                'status' => 'active',
            ]);
        $createRes->assertStatus(201);
        $vehicleId = $createRes->json('data.id');

        // List vehicles
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/vehicle/list?per_page=10')
            ->assertStatus(200)
            ->assertJsonFragment(['registration_no' => 'AS-01-AA-1111']);

        // Update vehicle
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/vehicle/{$vehicleId}", [
                'color' => 'Silver',
                'seating_capacity' => 8,
            ])
            ->assertStatus(200)
            ->assertJsonFragment(['color' => 'Silver', 'seating_capacity' => 8]);

        // Another vehicle_admin cannot delete someone else's vehicle
        $this->actingAs($otherVehicleAdmin, 'sanctum')
            ->deleteJson("/api/vehicle/{$vehicleId}")
            ->assertStatus(403);

        // Main admin deletes vehicle
        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/vehicle/{$vehicleId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('vehicles', ['id' => $vehicleId]);
    }

    public function test_vehicle_busy_schedule_and_availability_filtering(): void
    {
        [$admin, $vehicleAdmin] = $this->createUsers();

        $suv = Vehicle::create([
            'vehicle_admin_id' => $vehicleAdmin->id,
            'type' => 'SUV',
            'name' => 'Innova Crysta',
            'registration_no' => 'AS-01-BB-2222',
            'seating_capacity' => 7,
            'status' => 'active',
        ]);

        $sedan = Vehicle::create([
            'vehicle_admin_id' => $vehicleAdmin->id,
            'type' => 'Sedan',
            'name' => 'Swift Dzire',
            'registration_no' => 'AS-01-CC-3333',
            'seating_capacity' => 4,
            'status' => 'active',
        ]);

        $start = now()->addDays(2)->toDateString();
        $end = now()->addDays(4)->toDateString();

        // Reason "Other" without note -> 422
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->postJson('/api/vehicle/mark-busy', [
                'vehicle_id' => $suv->id,
                'start_date' => $start,
                'end_date' => $end,
                'reason' => 'Other',
            ])
            ->assertStatus(422);

        // Mark SUV busy
        $busyRes = $this->actingAs($vehicleAdmin, 'sanctum')
            ->postJson('/api/vehicle/mark-busy', [
                'vehicle_id' => $suv->id,
                'start_date' => $start,
                'end_date' => $end,
                'reason' => 'Maintenance',
            ]);
        $busyRes->assertStatus(201);
        $scheduleId = $busyRes->json('data.id');

        // Overlapping busy schedule -> 409
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->postJson('/api/vehicle/mark-busy', [
                'vehicle_id' => $suv->id,
                'start_date' => $start,
                'end_date' => $end,
                'reason' => 'Maintenance',
            ])
            ->assertStatus(409);

        // Availability check: SUV has is_available=false + overlapping_schedules, Sedan has is_available=true
        $availRes = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/admin/vehicles/availability?start_date={$start}&end_date={$end}");
        $availRes->assertStatus(200);
        $byId = collect($availRes->json('data'))->keyBy('id');
        $this->assertFalse($byId[$suv->id]['is_available']);
        $this->assertNotEmpty($byId[$suv->id]['overlapping_schedules']);
        $this->assertTrue($byId[$sedan->id]['is_available']);

        // Delete busy schedule -> SUV becomes available again
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->deleteJson("/api/vehicle/busy-schedules/{$scheduleId}")
            ->assertStatus(200);

        $availAfter = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/admin/vehicles/availability?start_date={$start}&end_date={$end}");
        $availAfter->assertStatus(200);
        $byIdAfter = collect($availAfter->json('data'))->keyBy('id');
        $this->assertTrue($byIdAfter[$suv->id]['is_available']);
    }

    public function test_booking_request_lifecycle_accept_cancel_and_replacement_vehicles(): void
    {
        [$admin, $vehicleAdmin] = $this->createUsers();

        $primary = Vehicle::create([
            'vehicle_admin_id' => $vehicleAdmin->id,
            'type' => 'SUV',
            'name' => 'Primary Innova',
            'registration_no' => 'AS-01-DD-4444',
            'seating_capacity' => 7,
            'status' => 'active',
        ]);

        $replacement = Vehicle::create([
            'vehicle_admin_id' => $vehicleAdmin->id,
            'type' => 'SUV',
            'name' => 'Backup Ertiga',
            'registration_no' => 'AS-01-EE-5555',
            'seating_capacity' => 7,
            'status' => 'active',
        ]);

        $start = now()->addDays(5)->toDateString();
        $end = now()->addDays(7)->toDateString();

        // Exceeding seating capacity -> 422
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vehicles/booking-requests', [
                'vehicle_id' => $primary->id,
                'start_date' => $start,
                'end_date' => $end,
                'passenger_count' => 10,
            ])
            ->assertStatus(422);

        // Create valid booking request -> 201 pending
        $reqRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vehicles/booking-requests', [
                'vehicle_id' => $primary->id,
                'start_date' => $start,
                'end_date' => $end,
                'passenger_count' => 5,
                'requested_price' => 4500,
                'note' => 'Guwahati airport pickup',
            ]);
        $reqRes->assertStatus(201);
        $bookingId = $reqRes->json('data.id');
        $this->assertEquals('pending', $reqRes->json('data.status'));

        // Vehicle Admin accepts booking -> creates VehicleBusySchedule (reason = Booking)
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->patchJson("/api/vehicle/booking-requests/{$bookingId}/status", [
                'status' => 'accepted',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('vehicle_booking_requests', [
            'id' => $bookingId,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('vehicle_busy_schedules', [
            'vehicle_id' => $primary->id,
            'reason' => 'Booking',
        ]);

        // Second booking request for same vehicle on overlapping dates -> 409 Conflict
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vehicles/booking-requests', [
                'vehicle_id' => $primary->id,
                'start_date' => $start,
                'end_date' => $end,
                'passenger_count' => 4,
            ])
            ->assertStatus(409);

        // Main Admin cancels accepted booking -> removes Booking busy schedule & returns replacement_vehicles
        $cancelRes = $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/vehicles/booking-requests/{$bookingId}/cancel", [
                'cancellation_note' => 'Client changed itinerary',
            ]);
        $cancelRes->assertStatus(200);
        $this->assertEquals('cancelled', $cancelRes->json('data.status'));

        $this->assertDatabaseMissing('vehicle_busy_schedules', [
            'vehicle_id' => $primary->id,
            'reason' => 'Booking',
        ]);

        $replacementIds = collect($cancelRes->json('replacement_vehicles'))->pluck('id')->all();
        $this->assertContains($replacement->id, $replacementIds);
        $this->assertNotContains($primary->id, $replacementIds);

        // Re-cancelling an already cancelled booking -> 422
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/vehicles/booking-requests/{$bookingId}/cancel")
            ->assertStatus(422);
    }

    public function test_booking_request_rejection_requires_note_and_blocks_re_cancel(): void
    {
        [$admin, $vehicleAdmin] = $this->createUsers();

        $vehicle = Vehicle::create([
            'vehicle_admin_id' => $vehicleAdmin->id,
            'type' => 'SUV',
            'name' => 'Scorpio N',
            'registration_no' => 'AS-01-FF-6666',
            'seating_capacity' => 7,
            'status' => 'active',
        ]);

        $start = now()->addDays(10)->toDateString();
        $end = now()->addDays(11)->toDateString();

        $reqRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vehicles/booking-requests', [
                'vehicle_id' => $vehicle->id,
                'start_date' => $start,
                'end_date' => $end,
                'passenger_count' => 4,
            ]);
        $reqRes->assertStatus(201);
        $bookingId = $reqRes->json('data.id');

        // Reject without rejection_note -> 422
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->patchJson("/api/vehicle/booking-requests/{$bookingId}/status", [
                'status' => 'rejected',
            ])
            ->assertStatus(422);

        // Reject with rejection_note -> 200
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->patchJson("/api/vehicle/booking-requests/{$bookingId}/status", [
                'status' => 'rejected',
                'rejection_note' => 'Driver unavailable',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('vehicle_booking_requests', [
            'id' => $bookingId,
            'status' => 'rejected',
            'rejection_note' => 'Driver unavailable',
        ]);

        // Main admin cannot cancel a rejected request -> 422
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/vehicles/booking-requests/{$bookingId}/cancel")
            ->assertStatus(422);
    }
}
