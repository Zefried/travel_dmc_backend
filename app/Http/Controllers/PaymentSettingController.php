<?php

namespace App\Http\Controllers;

use App\Models\PaymentFollowup;
use App\Models\PaymentSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentSettingController extends Controller
{
    public function show()
    {
        return response()->json([
            'status' => true,
            'data' => PaymentSetting::current(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'partial_payment_enabled' => 'required|boolean',
            'partial_payment_percent' => 'required|numeric|min:1|max:99',
        ]);

        $setting = PaymentSetting::current();
        $setting->update($validated);

        return response()->json([
            'status' => true,
            'message' => 'Payment settings updated.',
            'data' => $setting->fresh(),
        ]);
    }

    public function followups()
    {
        $rows = PaymentFollowup::with([
            'agent:id,name,email,phone',
            'proposal:id,reference_code,title',
            'booking:id,booking_reference,payment_mode,payment_plan,status',
        ])->latest()->get();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function markPaid(Request $request, $id)
    {
        $followup = PaymentFollowup::find($id);
        if (!$followup) {
            return response()->json(['status' => false, 'message' => 'Follow-up not found.'], 404);
        }

        if ($followup->status === 'paid') {
            return response()->json(['status' => false, 'message' => 'Already marked as paid.'], 422);
        }

        DB::transaction(function () use ($followup, $request) {
            $prevRemaining = (float) $followup->remaining_amount;
            $history = is_array($followup->history) ? $followup->history : [];
            $history[] = [
                'amount' => $prevRemaining,
                'note' => $request->input('notes') ?: 'Marked fully paid',
                'recorded_by' => $request->user()?->name ?? 'Admin',
                'recorded_at' => now()->toDateTimeString(),
            ];

            $followup->update([
                'paid_amount' => $followup->total_amount,
                'remaining_amount' => 0,
                'status' => 'paid',
                'paid_at' => now(),
                'notes' => $request->input('notes', $followup->notes),
                'history' => $history,
            ]);

            $booking = $followup->booking;
            if ($booking) {
                $booking->update([
                    'paid_amount' => $followup->total_amount,
                    'remaining_amount' => 0,
                    'status' => 'confirmed',
                ]);
            }
        });

        return response()->json([
            'status' => true,
            'message' => 'Follow-up marked as paid.',
            'data' => $followup->fresh(['agent:id,name,email,phone', 'proposal:id,reference_code,title', 'booking:id,booking_reference,payment_mode,payment_plan,status']),
        ]);
    }

    public function recordPayment(Request $request, $id)
    {
        $followup = PaymentFollowup::find($id);
        if (!$followup) {
            return response()->json(['status' => false, 'message' => 'Follow-up not found.'], 404);
        }
        if ($followup->status === 'paid') {
            return response()->json(['status' => false, 'message' => 'Already settled.'], 422);
        }

        $validated = $request->validate([
            'received_amount' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:255',
        ]);

        $total = (float) $followup->total_amount;
        $newPaid = min($total, round((float) $followup->paid_amount + (float) $validated['received_amount'], 2));
        $newRemaining = max(0, round($total - $newPaid, 2));
        $isSettled = $newRemaining <= 0;

        DB::transaction(function () use ($followup, $newPaid, $newRemaining, $isSettled, $validated, $request) {
            $history = is_array($followup->history) ? $followup->history : [];
            $history[] = [
                'amount' => round((float) $validated['received_amount'], 2),
                'note' => $validated['notes'] ?: 'Installment received',
                'recorded_by' => $request->user()?->name ?? 'Admin',
                'recorded_at' => now()->toDateTimeString(),
            ];

            $followup->update([
                'paid_amount' => $newPaid,
                'remaining_amount' => $newRemaining,
                'status' => $isSettled ? 'paid' : 'pending',
                'paid_at' => $isSettled ? now() : null,
                'notes' => $validated['notes'] ?? $followup->notes,
                'history' => $history,
            ]);

            if ($followup->booking) {
                $followup->booking->update([
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newRemaining,
                    'status' => $isSettled ? 'confirmed' : 'partially_paid',
                ]);
            }
        });

        return response()->json([
            'status' => true,
            'message' => $isSettled ? 'Follow-up settled in full.' : 'Partial installment recorded.',
            'data' => $followup->fresh(['agent:id,name,email,phone', 'proposal:id,reference_code,title', 'booking:id,booking_reference,payment_mode,payment_plan,status']),
        ]);
    }
}
