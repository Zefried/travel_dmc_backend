<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\City;
use App\Models\PaymentFollowup;
use App\Models\PaymentSetting;
use App\Models\Property;
use App\Models\Proposal;
use App\Models\ProposalBooking;
use App\Services\ProposalFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProposalController extends Controller
{
    private function ensureAllowedRole(Request $request): void
    {
        $role = $request->user()?->role;
        if (!in_array($role, ['admin', 'subadmin', 'agent', 'user'], true)) {
            abort(403, 'Unauthorized for proposals.');
        }
    }

    private function computeGross(float $netPrice, string $markupType, float $markupValue): float
    {
        if ($markupType === 'flat') {
            return round($netPrice + max(0, $markupValue), 2);
        }
        return round($netPrice + ($netPrice * max(0, $markupValue) / 100), 2);
    }

    public function cityCatalog(Request $request)
    {
        $this->ensureAllowedRole($request);

        $validated = $request->validate([
            'city_id' => 'required|integer|exists:cities,id',
        ]);

        $city = City::with('state:id,name')->findOrFail($validated['city_id']);

        $hotels = Property::query()
            ->with([
                'images',
                'roomTypes' => function ($q) {
                    $q->where('status', 'active')
                        ->with(['images', 'roomConfigurations' => fn ($cq) => $cq->where('status', 'active')]);
                },
            ])
            ->where('city_id', $city->id)
            ->where('status', 'active')
            ->orderByDesc('star_rating')
            ->orderBy('name')
            ->get();

        $activities = Activity::query()
            ->with(['activityTransfers' => fn ($q) => $q->where('status', 'active')])
            ->where('city_id', $city->id)
            ->where('status', 'active')
            ->orderBy('start_time')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'city' => $city,
                'hotels' => $hotels,
                'activities' => $activities,
            ],
        ]);
    }

    public function index(Request $request)
    {
        $this->ensureAllowedRole($request);

        $query = Proposal::with(['user:id,name,email', 'bookings'])->latest();
        if ($request->user()->role !== 'admin') {
            $query->where('user_id', $request->user()->id);
        }

        return response()->json([
            'status' => true,
            'data' => $query->get(),
        ]);
    }

    public function show(Request $request, $id)
    {
        $this->ensureAllowedRole($request);

        $proposal = Proposal::with(['user:id,name,email', 'bookings' => fn ($q) => $q->latest()])->find($id);
        if (!$proposal) {
            return response()->json(['status' => false, 'message' => 'Proposal not found.'], 404);
        }

        if ($request->user()->role !== 'admin' && (int) $proposal->user_id !== (int) $request->user()->id) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        return response()->json([
            'status' => true,
            'data' => $proposal,
            'payment_settings' => PaymentSetting::current(),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureAllowedRole($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'customer_name' => 'nullable|string|max:255',
            'customer_type' => 'nullable|string|max:100',
            'estimated_booking_date' => 'nullable|date',
            'flights_booked' => 'nullable|boolean',
            'markup_type' => 'nullable|in:percentage,flat',
            'markup_value' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'adults' => 'required|integer|min:1',
            'children' => 'nullable|integer|min:0',
            'total_nights' => 'required|integer|min:1',
            'total_price' => 'required|numeric|min:0',
            'per_adult_price' => 'nullable|numeric|min:0',
            'payload' => 'required|array',
            'status' => 'nullable|in:draft,sent,confirmed',
        ]);

        $netPrice = round((float) $validated['total_price'], 2);
        if ($stopError = app(ProposalFulfillmentService::class)->validateStops($validated['payload'])) {
            return response()->json(['status' => false, 'message' => $stopError], 422);
        }
        $isCustomer = $request->user()->role === 'user';
        $markupType = $isCustomer ? 'flat' : ($validated['markup_type'] ?? 'percentage');
        $markupValue = $isCustomer ? 0.0 : (float) ($validated['markup_value'] ?? 0);
        $grossPrice = $isCustomer ? $netPrice : $this->computeGross($netPrice, $markupType, $markupValue);
        $adults = (int) $validated['adults'];
        $perAdult = $adults > 0 ? round($grossPrice / $adults, 2) : $grossPrice;

        $proposal = Proposal::create([
            'user_id' => $request->user()->id,
            'reference_code' => 'PROP-' . strtoupper(Str::random(6)),
            'title' => $validated['title'],
            'customer_name' => $validated['customer_name'] ?? null,
            'customer_type' => $validated['customer_type'] ?? null,
            'estimated_booking_date' => $validated['estimated_booking_date'] ?? null,
            'flights_booked' => (bool) ($validated['flights_booked'] ?? false),
            'markup_type' => $markupType,
            'markup_value' => $markupValue,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'adults' => $adults,
            'children' => $validated['children'] ?? 0,
            'total_nights' => $validated['total_nights'],
            'net_price' => $netPrice,
            'gross_price' => $grossPrice,
            'total_price' => $grossPrice,
            'per_adult_price' => $perAdult,
            'payload' => $validated['payload'],
            'status' => $validated['status'] ?? 'draft',
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Proposal saved successfully.',
            'data' => $proposal,
        ], 201);
    }

    public function updateMarkup(Request $request, $id)
    {
        $this->ensureAllowedRole($request);

        if ($request->user()->role === 'user') {
            return response()->json(['status' => false, 'message' => 'Customers cannot modify markup.'], 403);
        }

        $proposal = Proposal::find($id);
        if (!$proposal) {
            return response()->json(['status' => false, 'message' => 'Proposal not found.'], 404);
        }
        if ($request->user()->role !== 'admin' && (int) $proposal->user_id !== (int) $request->user()->id) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'markup_type' => 'required|in:percentage,flat',
            'markup_value' => 'required|numeric|min:0',
        ]);

        $net = (float) ($proposal->net_price > 0 ? $proposal->net_price : $proposal->total_price);
        $gross = $this->computeGross($net, $validated['markup_type'], (float) $validated['markup_value']);
        $perAdult = $proposal->adults > 0 ? round($gross / $proposal->adults, 2) : $gross;

        $proposal->update([
            'net_price' => $net,
            'markup_type' => $validated['markup_type'],
            'markup_value' => $validated['markup_value'],
            'gross_price' => $gross,
            'total_price' => $gross,
            'per_adult_price' => $perAdult,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Markup updated.',
            'data' => $proposal->fresh(['user:id,name,email', 'bookings']),
        ]);
    }

    public function book(Request $request, $id)
    {
        $this->ensureAllowedRole($request);

        $proposal = Proposal::find($id);
        if (!$proposal) {
            return response()->json(['status' => false, 'message' => 'Proposal not found.'], 404);
        }
        if ($request->user()->role !== 'admin' && (int) $proposal->user_id !== (int) $request->user()->id) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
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

        $setting = PaymentSetting::current();
        if ($stopError = app(ProposalFulfillmentService::class)->validateStops($proposal->payload ?? [])) {
            return response()->json(['status' => false, 'message' => $stopError], 422);
        }
        $isCustomer = $request->user()->role === 'user';
        $paymentMode = $isCustomer ? 'net' : $validated['payment_mode'];
        $netAmount = (float) ($proposal->net_price > 0 ? $proposal->net_price : $proposal->total_price);
        $grossAmount = $isCustomer ? $netAmount : (float) ($proposal->gross_price > 0 ? $proposal->gross_price : $netAmount);
        $markupAmount = $isCustomer ? 0.0 : max(0, round($grossAmount - $netAmount, 2));
        $basePayable = $paymentMode === 'gross' ? $grossAmount : $netAmount;

        $isPartial = $validated['payment_plan'] === 'partial' && $setting->partial_payment_enabled;
        $paidAmount = $isPartial
            ? round($basePayable * ((float) $setting->partial_payment_percent / 100), 2)
            : $basePayable;
        $remainingAmount = max(0, round($basePayable - $paidAmount, 2));

        $result = DB::transaction(function () use ($proposal, $request, $validated, $paymentMode, $netAmount, $markupAmount, $grossAmount, $paidAmount, $remainingAmount, $isPartial) {
            $booking = ProposalBooking::create([
                'booking_reference' => 'BK-' . strtoupper(Str::random(7)),
                'proposal_id' => $proposal->id,
                'agent_id' => $request->user()->id,
                'payment_mode' => $paymentMode,
                'payment_plan' => $isPartial ? 'partial' : 'full',
                'net_amount' => $netAmount,
                'markup_amount' => $markupAmount,
                'gross_amount' => $grossAmount,
                'paid_amount' => $paidAmount,
                'remaining_amount' => $remainingAmount,
                'travelers' => $validated['travelers'],
                'special_occasion' => $validated['special_occasion'] ?? 'None',
                'contact_info' => $validated['contact_info'],
                'status' => $remainingAmount > 0 ? 'partially_paid' : 'confirmed',
            ]);

            $followup = null;
            if ($remainingAmount > 0) {
                $followup = PaymentFollowup::create([
                    'proposal_booking_id' => $booking->id,
                    'proposal_id' => $proposal->id,
                    'agent_id' => $request->user()->id,
                    'total_amount' => $paidAmount + $remainingAmount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'status' => 'pending',
                    'history' => [[
                        'amount' => $paidAmount,
                        'note' => 'Initial upfront payment (' . strtoupper($paymentMode) . ')',
                        'recorded_by' => $request->user()->name ?? 'Agent',
                        'recorded_at' => now()->toDateTimeString(),
                    ]],
                ]);
            }

            $proposal->update(['status' => 'confirmed']);
            app(ProposalFulfillmentService::class)->fulfill($proposal, $booking);

            return ['booking' => $booking, 'followup' => $followup];
        });

        return response()->json([
            'status' => true,
            'message' => 'Booking confirmed successfully.',
            'data' => $result['booking'],
            'followup' => $result['followup'],
        ], 201);
    }

    public function destroy(Request $request, $id)
    {
        $this->ensureAllowedRole($request);

        $proposal = Proposal::find($id);
        if (!$proposal) {
            return response()->json(['status' => false, 'message' => 'Proposal not found.'], 404);
        }

        if ($request->user()->role !== 'admin' && (int) $proposal->user_id !== (int) $request->user()->id) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        $proposal->delete();

        return response()->json(['status' => true, 'message' => 'Proposal deleted successfully.']);
    }
}
