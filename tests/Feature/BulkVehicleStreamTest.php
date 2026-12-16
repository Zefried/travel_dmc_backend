<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkVehicleStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_vehicle_stream_creates_vehicles_atomically(): void
    {
        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin@test.local',
            'phone' => '9999999999',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $vehicleAdmin = User::create([
            'name' => 'Guwahati Fleet',
            'email' => 'fleet@test.local',
            'phone' => '8888888888',
            'password' => bcrypt('secret123'),
            'role' => 'vehicle_admin',
        ]);

        $payload = [
            'vehicle_admin_id' => $vehicleAdmin->id,
            'vehicles' => [
                [
                    'name' => 'Innova Crysta',
                    'type' => 'SUV',
                    'model' => '2024 ZX',
                    'registration_no' => 'AS-01-AB-1234',
                    'seating_capacity' => 7,
                    'color' => 'White',
                    'driver_name' => 'Raju Das',
                    'driver_phone' => '9876543210',
                ],
                [
                    'name' => 'Force Tempo Traveller',
                    'type' => 'Tempo Traveller',
                    'model' => '17 Seater',
                    'registration_no' => 'AS-01-CD-5678',
                    'seating_capacity' => 17,
                    'color' => 'Silver',
                    'driver_name' => 'Bikash Kalita',
                    'driver_phone' => '9876500000',
                ],
            ],
        ];

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/vehicle/bulk-stream', $payload);

        $response->assertStatus(200);
        $streamed = $response->streamedContent();

        $this->assertStringContainsString('Bulk import complete! 2 vehicle(s) saved.', $streamed);
        $this->assertDatabaseHas('vehicles', [
            'vehicle_admin_id' => $vehicleAdmin->id,
            'registration_no' => 'AS-01-AB-1234',
            'name' => 'Innova Crysta',
        ]);
        $this->assertDatabaseHas('vehicles', [
            'vehicle_admin_id' => $vehicleAdmin->id,
            'registration_no' => 'AS-01-CD-5678',
            'seating_capacity' => 17,
        ]);
    }
}
