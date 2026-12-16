<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\PaymentFollowup;
use App\Models\Property;
use App\Models\ProposalBooking;
use App\Models\Room;
use App\Models\RoomBusySchedule;
use App\Models\RoomType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBookingRequest;
use App\Models\VehicleBusySchedule;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function adminDashboard(Request $request)
    {
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $recentProperties = Property::with(['city:id,name', 'country:id,name'])
            ->withCount(['roomTypes'])
            ->latest()
            ->take(5)
            ->get()
            ->map(function (Property $p) {
                $roomsCount = Room::whereIn('room_type_id', $p->roomTypes()->pluck('id'))->count();
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'city' => $p->city?->name ?? '—',
                    'country' => $p->country?->name ?? '—',
                    'room_types_count' => $p->room_types_count,
                    'rooms_count' => $roomsCount,
                    'status' => $p->status ?? 'active',
                ];
            });

        $bookingsQuery = ProposalBooking::with(['agent:id,name', 'proposal:id,title'])->latest();
        $followupsQuery = PaymentFollowup::where('status', 'pending');

        if ($fromDate) {
            $bookingsQuery->whereDate('created_at', '>=', $fromDate);
            $followupsQuery->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $bookingsQuery->whereDate('created_at', '<=', $toDate);
            $followupsQuery->whereDate('created_at', '<=', $toDate);
        }

        $totalBookings = (clone $bookingsQuery)->count();
        $recentBookings = $bookingsQuery->take(5)->get();

        return response()->json([
            'status' => true,
            'data' => [
                'stats' => [
                    'total_properties' => Property::count(),
                    'total_room_types' => RoomType::count(),
                    'total_rooms' => Room::count(),
                    'total_activities' => Activity::count(),
                    'total_vehicles' => Vehicle::count(),
                    'hotel_admins' => User::where('role', 'hotel_admin')->count(),
                    'total_bookings' => $totalBookings,
                    'pending_followup_due' => round((float) $followupsQuery->sum('remaining_amount'), 2),
                ],
                'recent_properties' => $recentProperties,
                'recent_bookings' => $recentBookings,
            ],
        ]);
    }

    public function hotelDashboard(Request $request)
    {
        $user = $request->user();
        $properties = Property::with(['city:id,name', 'state:id,name'])
            ->withCount('roomTypes')
            ->where('hotel_admin_id', $user->id)
            ->latest()
            ->get()
            ->map(function (Property $p) {
                $rtIds = $p->roomTypes()->pluck('id');
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'city' => $p->city?->name ?? '—',
                    'state' => $p->state?->name ?? '—',
                    'room_types_count' => $p->room_types_count,
                    'rooms_count' => Room::whereIn('room_type_id', $rtIds)->count(),
                    'status' => $p->status ?? 'active',
                ];
            });

        $today = now()->toDateString();
        $bookedRoomsToday = RoomBusySchedule::where('hotel_admin_id', $user->id)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->distinct('room_id')
            ->count('room_id');

        return response()->json([
            'status' => true,
            'data' => [
                'stats' => [
                    'total_properties' => $properties->count(),
                    'total_room_types' => $properties->sum('room_types_count'),
                    'total_rooms' => $properties->sum('rooms_count'),
                    'busy_rooms_today' => $bookedRoomsToday,
                ],
                'properties' => $properties,
            ],
        ]);
    }

    public function vehicleDashboard(Request $request)
    {
        $user = $request->user();
        $vehicles = Vehicle::where('vehicle_admin_id', $user->id)->latest()->get();

        $pendingRequests = VehicleBookingRequest::with(['vehicle:id,name,registration_no', 'mainAdmin:id,name'])
            ->where('vehicle_admin_id', $user->id)
            ->where('status', 'pending')
            ->latest()
            ->take(5)
            ->get();

        $schedules = VehicleBusySchedule::with('vehicle:id,name,registration_no')
            ->where('vehicle_admin_id', $user->id)
            ->whereDate('end_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->take(5)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'stats' => [
                    'total_vehicles' => $vehicles->count(),
                    'active_vehicles' => $vehicles->filter(fn ($v) => strtolower((string) $v->status) === 'active')->count(),
                    'inactive_vehicles' => $vehicles->filter(fn ($v) => strtolower((string) $v->status) !== 'active')->count(),
                    'pending_requests' => VehicleBookingRequest::where('vehicle_admin_id', $user->id)->where('status', 'pending')->count(),
                ],
                'vehicles' => $vehicles,
                'pending_requests' => $pendingRequests,
                'schedules' => $schedules,
            ],
        ]);
    }
}
