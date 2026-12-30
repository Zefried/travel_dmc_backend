<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\PaymentFollowup;
use App\Models\Property;
use App\Models\ProposalBooking;
use App\Models\RoomBusySchedule;
use App\Notifications\PaymentConfirmedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingManagementController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['admin', 'hotel_admin', 'agent', 'user'], true)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        $query = ProposalBooking::with([
            'agent:id,name,email,phone',
            'proposal:id,reference_code,title,start_date,end_date,adults,children,total_nights,payload',
            'followups:id,proposal_booking_id,remaining_amount,status',
        ])->latest();

        if (in_array($user->role, ['agent', 'user'], true)) {
            $query->where('agent_id', $user->id);
        }

        $bookings = $query->get();

        // Filter for hotel_admin: only bookings whose proposal stops include one of their properties
        $ownedPropertyIds = $user->role === 'hotel_admin'
            ? Property::where('hotel_admin_id', $user->id)->pluck('id')->all()
            : [];

        $enriched = $bookings->map(function (ProposalBooking $pb) use ($user, $ownedPropertyIds) {
            $stops = $pb->proposal?->payload['stops'] ?? [];
            if ($user->role === 'hotel_admin') {
                $matchesHotel = collect($stops)->contains(fn ($s) => in_array((int) ($s['hotelId'] ?? 0), $ownedPropertyIds, true));
                if (!$matchesHotel) {
                    return null;
                }
            }

            $allocatedBookings = Booking::with('rooms:id,room_type_id,room_no')
                ->where('booking_reference', 'like', $pb->booking_reference . '-S%')
                ->get();

            $roomNos = $allocatedBookings
                ->flatMap(fn ($b) => $b->rooms->pluck('room_no'))
                ->values()
                ->all();

            $hotelNames = collect($stops)
                ->map(fn ($s) => $s['hotelName'] ?? ($s['cityName'] ?? 'Hotel'))
                ->values()
                ->all();

            $arr = $pb->toArray();
            $arr['hotel_names'] = $hotelNames;
            $arr['allocated_rooms'] = $roomNos;
            return $arr;
        })->filter()->values();

        return response()->json([
            'status' => true,
            'data' => $enriched,
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:confirmed,payment_failed,cancelled',
            'note' => 'nullable|string|max:255',
        ]);

        $booking = ProposalBooking::with(['proposal', 'agent'])->find($id);
        if (!$booking) {
            return response()->json(['status' => false, 'message' => 'Booking not found.'], 404);
        }

        $targetStatus = $validated['status'];
        if (in_array($booking->status, ['cancelled', 'payment_failed'], true) && $booking->status === $targetStatus) {
            return response()->json(['status' => false, 'message' => "Booking is already {$targetStatus}."], 422);
        }

        DB::transaction(function () use ($booking, $targetStatus, $validated) {
            $locked = ProposalBooking::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            $locked->update(['status' => $targetStatus]);

            if (in_array($targetStatus, ['cancelled', 'payment_failed'], true)) {
                // Release RoomBusySchedule rows created for this booking
                RoomBusySchedule::where('reason', 'Booking')
                    ->where('note', 'like', "%{$locked->booking_reference}%")
                    ->delete();

                // Mark linked room bookings cancelled
                Booking::where('booking_reference', 'like', $locked->booking_reference . '-S%')
                    ->update(['status' => 'cancelled']);

                // Cancel any pending payment follow-ups
                PaymentFollowup::where('proposal_booking_id', $locked->id)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'cancelled',
                        'notes' => $validated['note'] ?? "Booking marked {$targetStatus} by admin",
                    ]);

                if ($locked->proposal) {
                    $locked->proposal->update(['status' => 'cancelled']);
                }
            }
        });

        if ($booking->agent) {
            $booking->agent->notify(new PaymentConfirmedNotification([
                'message' => "Booking {$booking->booking_reference} status updated to {$targetStatus}.",
                'booking_reference' => $booking->booking_reference,
                'paid_amount' => $booking->paid_amount,
                'remaining_amount' => $booking->remaining_amount,
                'agent_name' => $booking->agent->name,
                'link' => '/dashboard/bookings',
            ]));
        }

        return response()->json([
            'status' => true,
            'message' => "Booking status updated to {$targetStatus}.",
            'data' => $booking->fresh(),
        ]);
    }

    public function destroy($id)
    {
        $booking = ProposalBooking::find($id);
        if (!$booking) {
            return response()->json(['status' => false, 'message' => 'Booking not found.'], 404);
        }

        DB::transaction(function () use ($booking) {
            RoomBusySchedule::where('reason', 'Booking')
                ->where('note', 'like', "%{$booking->booking_reference}%")
                ->delete();

            Booking::where('booking_reference', 'like', $booking->booking_reference . '-S%')
                ->delete();

            PaymentFollowup::where('proposal_booking_id', $booking->id)->delete();

            if ($booking->proposal) {
                $booking->proposal->update(['status' => 'draft']);
            }

            $booking->delete();
        });

        return response()->json([
            'status' => true,
            'message' => 'Booking deleted successfully.',
        ]);
    }

    public function agentDashboard(Request $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['agent', 'user', 'admin'], true)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        $bookings = ProposalBooking::with('proposal:id,reference_code,title,start_date,end_date,total_nights')
            ->where('agent_id', $user->id)
            ->latest()
            ->get();

        $followups = PaymentFollowup::with([
            'proposal:id,reference_code,title',
            'booking:id,booking_reference,payment_mode,status',
        ])->where('agent_id', $user->id)->latest()->get();

        $proposalsCount = \App\Models\Proposal::where('user_id', $user->id)->count();
        $pendingDue = $followups->where('status', 'pending')->sum(fn ($f) => (float) $f->remaining_amount);
        $markupEarnings = $user->role === 'user'
            ? 0.0
            : $bookings
                ->where('payment_mode', 'gross')
                ->where('status', 'confirmed')
                ->sum(fn ($b) => (float) $b->markup_amount);

        return response()->json([
            'status' => true,
            'data' => [
                'summary' => [
                    'total_proposals' => $proposalsCount,
                    'total_bookings' => $bookings->count(),
                    'pending_due_amount' => round($pendingDue, 2),
                    'markup_earnings' => round($markupEarnings, 2),
                ],
                'bookings' => $bookings->take(10)->values(),
                'followups' => $followups,
            ],
        ]);
    }
}
