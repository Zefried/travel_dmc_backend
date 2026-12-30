<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentFollowup;
use App\Models\PaymentSetting;
use App\Models\Proposal;
use App\Models\ProposalBooking;
use App\Models\User;
use App\Notifications\PaymentConfirmedNotification;
use App\Services\ProposalFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RazorpayController extends Controller
{
    public function createOrder(Request $request)
    {
        $validated = $request->validate([
            'proposal_id' => 'required|integer|exists:proposals,id',
            'payment_mode' => 'required|in:net,gross',
            'payment_plan' => 'required|in:full,partial',
            'special_occasion' => 'nullable|string|max:50',
            'travelers' => 'required|array|min:1',
            'travelers.*.title' => 'required|string|max:10',
            'travelers.*.first_name' => 'required|string|max:100',
            'travelers.*.last_name' => 'required|string|max:100',
            'travelers.*.bed_preference' => 'nullable|string|max:50',
            'contact_info' => 'required|array',
            'contact_info.email' => 'required|email',
            'contact_info.phone' => 'required|string|max:40',
            'contact_info.city' => 'required|string|max:120',
            'contact_info.client_profile' => 'nullable|string|max:120',
            'contact_info.agent_reference' => 'nullable|string|max:120',
        ]);

        $proposal = Proposal::findOrFail($validated['proposal_id']);
        $user = $request->user();
        if ($user->role !== 'admin' && (int) $proposal->user_id !== (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        $fulfillment = app(ProposalFulfillmentService::class);
        if ($stopError = $fulfillment->validateStops($proposal->payload ?? [])) {
            return response()->json(['status' => false, 'message' => $stopError], 422);
        }
        if ($availabilityError = $fulfillment->checkAvailability($proposal)) {
            return response()->json(['status' => false, 'message' => $availabilityError], 409);
        }

        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if (!$key || !$secret) {
            return response()->json(['status' => false, 'message' => 'Razorpay credentials are not configured.'], 500);
        }

        $isCustomer = $user->role === 'user';
        $paymentMode = $isCustomer ? 'net' : $validated['payment_mode'];
        $setting = PaymentSetting::current();
        $netAmount = (float) ($proposal->net_price > 0 ? $proposal->net_price : $proposal->total_price);
        $grossAmount = $isCustomer ? $netAmount : (float) ($proposal->gross_price > 0 ? $proposal->gross_price : $netAmount);
        $basePayable = $paymentMode === 'gross' ? $grossAmount : $netAmount;
        $isPartial = $validated['payment_plan'] === 'partial' && $setting->partial_payment_enabled;

        $payNowAmount = $isPartial
            ? round($basePayable * ((float) $setting->partial_payment_percent / 100), 2)
            : $basePayable;
        $amountPaise = (int) round($payNowAmount * 100);

        $rzpRes = Http::withBasicAuth($key, $secret)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => 'rcpt_' . $proposal->reference_code . '_' . Str::random(4),
            ]);

        if (!$rzpRes->successful()) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to create Razorpay order.',
                'error' => $rzpRes->json(),
            ], 502);
        }

        $orderId = $rzpRes->json('id');

        $payment = Payment::create([
            'user_id' => $user->id,
            'proposal_id' => $proposal->id,
            'razorpay_order_id' => $orderId,
            'amount' => $payNowAmount,
            'currency' => 'INR',
            'payment_mode' => $paymentMode,
            'payment_plan' => $isPartial ? 'partial' : 'full',
            'status' => 'created',
            'meta' => [
                'travelers' => $validated['travelers'],
                'special_occasion' => $validated['special_occasion'] ?? 'None',
                'contact_info' => $validated['contact_info'],
            ],
        ]);

        return response()->json([
            'status' => true,
            'data' => [
                'key' => $key,
                'order_id' => $orderId,
                'amount_paise' => $amountPaise,
                'amount' => $payNowAmount,
                'currency' => 'INR',
                'payment_id' => $payment->id,
                'proposal_title' => $proposal->title,
            ],
        ], 201);
    }

    public function verifyPayment(Request $request)
    {
        $validated = $request->validate([
            'razorpay_order_id' => 'required|string',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature' => 'required|string',
            'proposal_id' => 'nullable|integer',
        ]);

        $payment = Payment::where('razorpay_order_id', $validated['razorpay_order_id'])->first();
        if (!$payment) {
            return response()->json(['status' => false, 'message' => 'Payment order not found.'], 404);
        }

        // Ownership & proposal validation
        $user = $request->user();
        if ($user->role !== 'admin' && (int) $payment->user_id !== (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Unauthorized payment access.'], 403);
        }
        if (!empty($validated['proposal_id']) && (int) $payment->proposal_id !== (int) $validated['proposal_id']) {
            return response()->json(['status' => false, 'message' => 'Payment does not match proposal.'], 422);
        }

        // Verify HMAC-SHA256 Checkout signature without corrupting existing payment status
        $secret = (string) config('services.razorpay.secret');
        $expectedSignature = hash_hmac(
            'sha256',
            $validated['razorpay_order_id'] . '|' . $validated['razorpay_payment_id'],
            $secret
        );

        if (!hash_equals($expectedSignature, $validated['razorpay_signature'])) {
            return response()->json(['status' => false, 'message' => 'Invalid Razorpay signature.'], 422);
        }

        // Idempotent fast-path if already processed
        if ($payment->status === 'paid' && $payment->proposal_booking_id) {
            return response()->json([
                'status' => true,
                'message' => 'Payment already verified.',
                'data' => ProposalBooking::find($payment->proposal_booking_id),
                'payment' => $payment,
                'followup' => PaymentFollowup::where('proposal_booking_id', $payment->proposal_booking_id)->first(),
            ]);
        }

        // Server-side verification via Razorpay Payments API
        $key = (string) config('services.razorpay.key');
        $rzpFetch = Http::withBasicAuth($key, $secret)
            ->get("https://api.razorpay.com/v1/payments/{$validated['razorpay_payment_id']}");

        if (!$rzpFetch->successful()) {
            return response()->json(['status' => false, 'message' => 'Unable to verify payment with Razorpay API.'], 502);
        }

        $rzpData = $rzpFetch->json();
        $expectedPaise = (int) round((float) $payment->amount * 100);
        if (
            ($rzpData['order_id'] ?? null) !== $payment->razorpay_order_id ||
            ($rzpData['status'] ?? null) !== 'captured' ||
            strtoupper((string) ($rzpData['currency'] ?? '')) !== strtoupper($payment->currency) ||
            (int) ($rzpData['amount'] ?? 0) !== $expectedPaise
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Razorpay payment details mismatch (amount, currency, order, or status).',
            ], 422);
        }

        $result = $this->confirmCapturedPayment(
            $payment->id,
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        );

        return response()->json([
            'status' => true,
            'message' => $result['newly_confirmed'] ? 'Razorpay payment verified and booking confirmed.' : 'Payment already verified.',
            'data' => $result['booking'],
            'payment' => $result['payment'],
            'followup' => $result['followup'],
        ]);
    }

    public function webhook(Request $request)
    {
        $webhookSecret = (string) config('services.razorpay.webhook_secret');
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawBody = $request->getContent();

        if (!$webhookSecret || !$signature) {
            return response()->json(['status' => false, 'message' => 'Webhook signature missing.'], 400);
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        if (!hash_equals($expected, $signature)) {
            return response()->json(['status' => false, 'message' => 'Invalid webhook signature.'], 400);
        }

        $event = $request->input('event');
        $entity = $request->input('payload.payment.entity', []);
        $orderId = $entity['order_id'] ?? null;
        $paymentId = $entity['id'] ?? null;

        if (!$orderId || !$paymentId) {
            return response()->json(['status' => true, 'message' => 'Ignored event without order_id.']);
        }

        $payment = Payment::where('razorpay_order_id', $orderId)->first();
        if (!$payment) {
            return response()->json(['status' => true, 'message' => 'Order not tracked locally.']);
        }

        if ($event === 'payment.captured') {
            $expectedPaise = (int) round((float) $payment->amount * 100);
            if (
                strtoupper((string) ($entity['currency'] ?? '')) !== strtoupper($payment->currency) ||
                (int) ($entity['amount'] ?? 0) !== $expectedPaise
            ) {
                return response()->json(['status' => false, 'message' => 'Amount or currency mismatch.'], 422);
            }

            $this->confirmCapturedPayment($payment->id, $paymentId, $payment->razorpay_signature);
        } elseif ($event === 'payment.failed') {
            DB::transaction(function () use ($payment, $paymentId) {
                $locked = Payment::where('id', $payment->id)->lockForUpdate()->first();
                if ($locked && $locked->status === 'created') {
                    $locked->update([
                        'razorpay_payment_id' => $locked->razorpay_payment_id ?: $paymentId,
                        'status' => 'failed',
                    ]);
                }
            });
        }

        return response()->json(['status' => true]);
    }

    private function confirmCapturedPayment(int $paymentId, string $rzpPaymentId, ?string $signature): array
    {
        $txResult = DB::transaction(function () use ($paymentId, $rzpPaymentId, $signature) {
            $locked = Payment::where('id', $paymentId)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid' && $locked->proposal_booking_id) {
                return [
                    'newly_confirmed' => false,
                    'booking' => ProposalBooking::find($locked->proposal_booking_id),
                    'payment' => $locked,
                    'followup' => PaymentFollowup::where('proposal_booking_id', $locked->proposal_booking_id)->first(),
                    'proposal' => Proposal::find($locked->proposal_id),
                ];
            }

            $proposal = Proposal::where('id', $locked->proposal_id)->lockForUpdate()->firstOrFail();
            $netAmount = (float) ($proposal->net_price > 0 ? $proposal->net_price : $proposal->total_price);
            $grossAmount = (float) ($proposal->gross_price > 0 ? $proposal->gross_price : $netAmount);
            $markupAmount = max(0, round($grossAmount - $netAmount, 2));
            $basePayable = $locked->payment_mode === 'gross' ? $grossAmount : $netAmount;
            $paidAmount = (float) $locked->amount;
            $remainingAmount = max(0, round($basePayable - $paidAmount, 2));
            $meta = $locked->meta ?? [];

            $booking = ProposalBooking::create([
                'booking_reference' => 'BK-' . strtoupper(Str::random(7)),
                'proposal_id' => $proposal->id,
                'agent_id' => $locked->user_id,
                'payment_mode' => $locked->payment_mode,
                'payment_plan' => $locked->payment_plan,
                'net_amount' => $netAmount,
                'markup_amount' => $markupAmount,
                'gross_amount' => $grossAmount,
                'paid_amount' => $paidAmount,
                'remaining_amount' => $remainingAmount,
                'travelers' => $meta['travelers'] ?? [],
                'special_occasion' => $meta['special_occasion'] ?? 'None',
                'contact_info' => $meta['contact_info'] ?? [],
                'status' => $remainingAmount > 0 ? 'partially_paid' : 'confirmed',
            ]);

            $locked->update([
                'proposal_booking_id' => $booking->id,
                'razorpay_payment_id' => $rzpPaymentId,
                'razorpay_signature' => $signature ?? $locked->razorpay_signature,
                'status' => 'paid',
            ]);

            $followup = null;
            if ($remainingAmount > 0) {
                $agentUser = User::find($locked->user_id);
                $followup = PaymentFollowup::create([
                    'proposal_booking_id' => $booking->id,
                    'proposal_id' => $proposal->id,
                    'agent_id' => $locked->user_id,
                    'total_amount' => $paidAmount + $remainingAmount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'status' => 'pending',
                    'history' => [[
                        'amount' => $paidAmount,
                        'note' => 'Initial upfront payment (' . strtoupper($locked->payment_mode) . ' • ' . $rzpPaymentId . ')',
                        'recorded_by' => $agentUser?->name ?? 'Agent',
                        'recorded_at' => now()->toDateTimeString(),
                    ]],
                ]);
            }

            $proposal->update(['status' => 'confirmed']);
            app(ProposalFulfillmentService::class)->fulfill($proposal, $booking);

            return [
                'newly_confirmed' => true,
                'booking' => $booking,
                'payment' => $locked->fresh(),
                'followup' => $followup,
                'proposal' => $proposal,
            ];
        });

        if ($txResult['newly_confirmed']) {
            $booking = $txResult['booking'];
            $proposal = $txResult['proposal'];
            $agent = User::find($booking->agent_id);
            $paidAmount = (float) $booking->paid_amount;
            $remainingAmount = (float) $booking->remaining_amount;

            if ($agent) {
                $agentMsg = $remainingAmount > 0
                    ? "Partial payment of ₹{$paidAmount} received for {$booking->booking_reference}. Remaining ₹{$remainingAmount} scheduled for follow-up."
                    : "Full payment of ₹{$paidAmount} confirmed for {$booking->booking_reference}.";

                $agent->notify(new PaymentConfirmedNotification([
                    'message' => $agentMsg,
                    'booking_reference' => $booking->booking_reference,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'agent_name' => $agent->name,
                    'link' => "/dashboard/proposals/{$proposal->id}",
                ]));
            }

            $adminMsg = $remainingAmount > 0
                ? "Agent " . ($agent?->name ?? 'Agent') . " paid ₹{$paidAmount} ({$booking->booking_reference}). Pending follow-up: ₹{$remainingAmount}."
                : "Agent " . ($agent?->name ?? 'Agent') . " completed full payment of ₹{$paidAmount} ({$booking->booking_reference}).";

            User::where('role', 'admin')->get()->each(function (User $admin) use ($adminMsg, $booking, $paidAmount, $remainingAmount, $agent) {
                $admin->notify(new PaymentConfirmedNotification([
                    'message' => $adminMsg,
                    'booking_reference' => $booking->booking_reference,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'agent_name' => $agent?->name,
                    'link' => '/dashboard/payment-followups',
                ]));
            });
        }

        return $txResult;
    }
}
