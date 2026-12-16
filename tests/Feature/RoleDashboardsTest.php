<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Property;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleDashboardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_hotel_and_vehicle_dashboards_return_live_db_counts(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'a@t.local', 'phone' => '9999999999', 'password' => bcrypt('secret123'), 'role' => 'admin']);
        $hotelAdmin = User::create(['name' => 'Hotel', 'email' => 'h@t.local', 'phone' => '7777777777', 'password' => bcrypt('secret123'), 'role' => 'hotel_admin']);
        $vehicleAdmin = User::create(['name' => 'Vehicle', 'email' => 'v@t.local', 'phone' => '6666666666', 'password' => bcrypt('secret123'), 'role' => 'vehicle_admin']);

        $c = Country::create(['name' => 'India', 'code' => 'IN', 'status' => 'active']);
        $s = State::create(['country_id' => $c->id, 'name' => 'Assam', 'code' => 'AS', 'status' => 'active']);
        $city = City::create(['state_id' => $s->id, 'name' => 'Guwahati', 'status' => 'active']);

        $prop = Property::create(['hotel_admin_id' => $hotelAdmin->id, 'name' => 'Greenwood Hotel', 'type' => 'hotel', 'star_rating' => 4, 'country_id' => $c->id, 'state_id' => $s->id, 'city_id' => $city->id, 'status' => 'active']);
        $rt = RoomType::create(['property_id' => $prop->id, 'name' => 'Deluxe', 'type' => 'Deluxe', 'max_adults' => 2, 'max_children' => 1, 'max_occupancy' => 2, 'base_price' => 3000, 'status' => 'active']);
        Room::create(['room_type_id' => $rt->id, 'room_no' => '101', 'status' => 'active']);
        Room::create(['room_type_id' => $rt->id, 'room_no' => '102', 'status' => 'active']);

        Vehicle::create(['vehicle_admin_id' => $vehicleAdmin->id, 'name' => 'Innova', 'type' => 'SUV', 'registration_no' => 'AS01AB1234', 'seating_capacity' => 7, 'status' => 'active']);

        // Admin dashboard
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.total_properties', 1)
            ->assertJsonPath('data.stats.total_rooms', 2)
            ->assertJsonPath('data.stats.total_vehicles', 1)
            ->assertJsonFragment(['name' => 'Greenwood Hotel']);

        // Hotel dashboard
        $this->actingAs($hotelAdmin, 'sanctum')
            ->getJson('/api/hotel/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.total_properties', 1)
            ->assertJsonPath('data.stats.total_rooms', 2);

        // Vehicle dashboard
        $this->actingAs($vehicleAdmin, 'sanctum')
            ->getJson('/api/vehicle/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.total_vehicles', 1)
            ->assertJsonPath('data.stats.active_vehicles', 1);
    }
}
