<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Property;
use App\Models\Proposal;
use App\Models\ProposalBooking;
use App\Models\Room;
use App\Models\RoomBusySchedule;
use App\Models\RoomType;
use App\Notifications\PaymentConfirmedNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class ProposalFulfillmentService
{
    /**
     * Ensure proposal payload contains at least one city stop with an active hotel and matching active room type.
     */
    public function validateStops(array $payload): ?string
    {
        $stops = $payload['stops'] ?? [];
        if (!is_array($stops) || count($stops) === 0) {
            return 'At least one city with a hotel and room must be selected.';
        }

        foreach ($stops as $idx => $stop) {
            $hotelId = $stop['hotelId'] ?? null;
            $roomTypeId = $stop['roomTypeId'] ?? null;
            $cityLabel = $stop['cityName'] ?? ('Stop #' . ($idx + 1));

            if (!$hotelId || !$roomTypeId) {
                return "Hotel and Room Type are required for {$cityLabel}.";
            }

            $property = Property::where('id', $hotelId)->whereRaw('LOWER(status) = ?', ['active'])->first();
            if (!$property) {
                return "Selected hotel for {$cityLabel} is inactive or does not exist.";
            }

            $roomType = RoomType::where('id', $roomTypeId)
                ->where('property_id', $property->id)
                ->whereRaw('LOWER(status) = ?', ['active'])
                ->first();
            if (!$roomType) {
                return "Selected room type does not belong to {$property->name} or is inactive.";
            }
        }

        return null;
    }

    /**
     * Check if every stop with physical rooms configured has enough free rooms for the proposal dates.
     */
    public function checkAvailability(Proposal $proposal): ?string
    {
        $stops = $proposal->payload['stops'] ?? [];
        if (!is_array($stops) || count($stops) === 0) {
            return null;
        }

        $cursorDate = Carbon::parse($proposal->start_date);
        foreach ($stops as $stop) {
            $nights = max(1, (int) ($stop['nights'] ?? 1));
            $checkIn = $cursorDate->toDateString();
            $checkOut = $cursorDate->copy()->addDays($nights)->toDateString();
            $cursorDate = $cursorDate->copy()->addDays($nights);

            $roomTypeId = $stop['roomTypeId'] ?? null;
            if (!$roomTypeId) continue;

            $roomType = RoomType::find($roomTypeId);
            if (!$roomType) continue;

            $totalActiveRooms = Room::where('room_type_id', $roomType->id)
                ->whereRaw('LOWER(status) = ?', ['active'])
                ->count();
            if ($totalActiveRooms === 0) continue; // No physical rooms seeded yet

            $maxOcc = max(1, (int) ($roomType->max_occupancy ?: $roomType->max_adults ?: 2));
            $roomsNeeded = max(1, (int) ceil($proposal->adults / $maxOcc));

            $freeCount = Room::query()
                ->where('room_type_id', $roomType->id)
                ->whereRaw('LOWER(status) = ?', ['active'])
                ->whereDoesntHave('busySchedules', function ($q) use ($checkIn, $checkOut) {
                    $q->where('start_date', '<', $checkOut)
                        ->where('end_date', '>', $checkIn);
                })
                ->count();

            if ($freeCount < $roomsNeeded) {
                $hotelName = $stop['hotelName'] ?? ($stop['cityName'] ?? 'Selected hotel');
                return "Only {$freeCount} room(s) available in {$hotelName} ({$roomType->name}) for {$checkIn} to {$checkOut}, but {$roomsNeeded} required.";
            }
        }

        return null;
    }

    /**
     * Allocate available rooms, block them in RoomBusySchedule, and notify Hotel Admins.
     */
    public function fulfill(Proposal $proposal, ProposalBooking $bookingRecord): array
    {
        $stops = $proposal->payload['stops'] ?? [];
        if (!is_array($stops) || count($stops) === 0) {
            return [];
        }

        $cursorDate = Carbon::parse($proposal->start_date);
        $allocatedSummary = [];

        foreach ($stops as $idx => $stop) {
            $nights = max(1, (int) ($stop['nights'] ?? 1));
            $checkIn = $cursorDate->toDateString();
            $checkOut = $cursorDate->copy()->addDays($nights)->toDateString();
            $cursorDate = $cursorDate->copy()->addDays($nights);

            $hotelId = $stop['hotelId'] ?? null;
            $roomTypeId = $stop['roomTypeId'] ?? null;
            if (!$hotelId || !$roomTypeId) {
                continue;
            }

            $property = Property::with('hotelAdmin')->find($hotelId);
            $roomType = RoomType::find($roomTypeId);
            if (!$property || !$roomType) {
                continue;
            }

            $maxOcc = max(1, (int) ($roomType->max_occupancy ?: $roomType->max_adults ?: 2));
            $roomsNeeded = max(1, (int) ceil($proposal->adults / $maxOcc));

            $freeRooms = Room::query()
                ->where('room_type_id', $roomType->id)
                ->whereRaw('LOWER(status) = ?', ['active'])
                ->whereDoesntHave('busySchedules', function ($q) use ($checkIn, $checkOut) {
                    $q->where('start_date', '<', $checkOut)
                        ->where('end_date', '>', $checkIn);
                })
                ->lockForUpdate()
                ->take($roomsNeeded)
                ->get();

            $booking = Booking::create([
                'booking_reference' => $bookingRecord->booking_reference . '-S' . ($idx + 1),
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'adults' => $proposal->adults,
                'children' => $proposal->children,
                'status' => 'confirmed',
                'total_amount' => $bookingRecord->paid_amount,
                'notes' => "Proposal {$proposal->reference_code} ({$property->name})",
            ]);

            if ($freeRooms->isNotEmpty()) {
                $booking->rooms()->attach($freeRooms->pluck('id')->all());

                foreach ($freeRooms as $room) {
                    RoomBusySchedule::create([
                        'room_id' => $room->id,
                        'hotel_admin_id' => $property->hotel_admin_id,
                        'start_date' => $checkIn,
                        'end_date' => $checkOut,
                        'reason' => 'Booking',
                        'note' => "Booked via {$bookingRecord->booking_reference} ({$proposal->reference_code})",
                    ]);
                }
            } else {
                Log::warning('No free physical rooms found during proposal fulfillment', [
                    'proposal_id' => $proposal->id,
                    'property_id' => $property->id,
                    'room_type_id' => $roomType->id,
                ]);
            }

            if ($property->hotelAdmin) {
                $property->hotelAdmin->notify(new PaymentConfirmedNotification([
                    'message' => "New confirmed booking {$bookingRecord->booking_reference} at {$property->name} ({$checkIn} to {$checkOut}) — {$freeRooms->count()} room(s) allocated.",
                    'booking_reference' => $bookingRecord->booking_reference,
                    'paid_amount' => $bookingRecord->paid_amount,
                    'remaining_amount' => $bookingRecord->remaining_amount,
                    'agent_name' => $bookingRecord->agent?->name,
                    'link' => "/dashboard/inventory/analytics/{$property->id}",
                ]));
            }

            $allocatedSummary[] = [
                'property_id' => $property->id,
                'room_type_id' => $roomType->id,
                'booking_id' => $booking->id,
                'room_ids' => $freeRooms->pluck('id')->all(),
            ];
        }

        return $allocatedSummary;
    }
}
