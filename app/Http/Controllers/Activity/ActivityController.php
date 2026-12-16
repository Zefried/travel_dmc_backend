<?php

namespace App\Http\Controllers\Activity;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityTransfer;
use App\Models\City;
use App\Models\State;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ActivityController extends Controller
{

    protected function activityRules(): array
    {
        return [
            'country_id' =>
                'required|integer|exists:countries,id',

            'state_id' =>
                'required|integer|exists:states,id',

            'city_id' =>
                'required|integer|exists:cities,id',

            'name' =>
                'required|string|max:255',

            'category' =>
                'nullable|string|max:255',

            'description' =>
                'nullable|string',

            'duration' =>
                'required|numeric|min:0.1',

            'duration_unit' =>
                'required|in:minutes,hours,days',

            'start_time' =>
                'required|date_format:H:i',

            'end_time' =>
                'nullable|date_format:H:i|after:start_time',

            'base_price' =>
                'required|numeric|min:0',

            'status' =>
                'nullable|in:active,inactive',

            'transfers' => 'nullable|array',
            'transfers.*.name' => 'required|string|max:255',
            'transfers.*.transfer_type' => 'required|in:shared,private',
            'transfers.*.transfer_duration' => 'nullable|integer|min:1',
            'transfers.*.transfer_duration_unit' => 'nullable|in:minutes,hours',
            'transfers.*.transfer_price' => 'required|numeric|min:0',
            'transfers.*.pickup_type' => 'required|in:hotel_pickup,meeting_point,airport',
            'transfers.*.pickup_description' => 'nullable|string',
        ];
    }


    protected function activityUpdateRules(): array
    {
        return [
            'country_id' =>
                'sometimes|integer|exists:countries,id',

            'state_id' =>
                'sometimes|integer|exists:states,id',

            'city_id' =>
                'sometimes|integer|exists:cities,id',

            'name' =>
                'sometimes|string|max:255',

            'category' =>
                'sometimes|nullable|string|max:255',

            'description' =>
                'sometimes|nullable|string',

            'duration' =>
                'sometimes|numeric|min:0.1',

            'duration_unit' =>
                'sometimes|in:minutes,hours,days',

            'start_time' =>
                'sometimes|date_format:H:i',

            'end_time' =>
                'sometimes|nullable|date_format:H:i|after:start_time',

            'base_price' =>
                'sometimes|numeric|min:0',

            'status' =>
                'sometimes|nullable|in:active,inactive',
        ];
    }


    public function store(Request $request)
    {
        try {

            $validated = $request->validate(
                $this->activityRules()
            );

            $transfers = $validated['transfers'] ?? [];
            unset($validated['transfers']);

            $activity = DB::transaction(function () use ($validated, $transfers) {
                $created = Activity::create($validated);

                foreach ($transfers as $tr) {
                    ActivityTransfer::create([
                        'activity_id' => $created->id,
                        'name' => $tr['name'],
                        'transfer_type' => $tr['transfer_type'],
                        'transfer_duration' => $tr['transfer_duration'] ?? null,
                        'transfer_duration_unit' => $tr['transfer_duration_unit'] ?? 'minutes',
                        'transfer_price' => $tr['transfer_price'],
                        'pickup_type' => $tr['pickup_type'],
                        'pickup_description' => $tr['pickup_description'] ?? null,
                        'status' => 'active',
                    ]);
                }

                return $created->load('activityTransfers');
            });

            return response()->json([
                'status' => true,
                'message' => 'Activity and transfers created successfully.',
                'data' => $activity,
            ], 201);


        } catch (ValidationException $e) {

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);


        } catch (Throwable $e) {

            Log::error('Failed to create activity', [
                'error' => $e->getMessage(),
            ]);


            return response()->json([
                'status' => false,
                'message' => 'Failed to create activity.',
            ], 500);
        }
    }


    public function update(Request $request, $id)
    {
        try {

            $activity = Activity::find($id);


            if (!$activity) {

                return response()->json([
                    'status' => false,
                    'message' => 'Activity not found.',
                ], 404);
            }


            $validated = $request->validate(
                $this->activityUpdateRules()
            );


            $activity->update(
                $validated
            );


            return response()->json([
                'status' => true,
                'message' => 'Activity updated successfully.',
                'data' => $activity->fresh(),
            ], 200);


        } catch (ValidationException $e) {

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);


        } catch (Throwable $e) {

            Log::error('Failed to update activity', [
                'activity_id' => $id,
                'error' => $e->getMessage(),
            ]);


            return response()->json([
                'status' => false,
                'message' => 'Failed to update activity.',
            ], 500);
        }
    }

    public function list(Request $request)
    {
        try {

            $query = Activity::with([
                'country',
                'state',
                'city',
                'activityTransfers',
            ])->latest();

            if ($request->filled('country_id')) {
                $query->where('country_id', $request->country_id);
            }

            if ($request->filled('state_id')) {
                $query->where('state_id', $request->state_id);
            }

            if ($request->filled('city_id')) {
                $query->where('city_id', $request->city_id);
            }

            $perPage = max(1, min($request->integer('per_page', 10), 100));
            $activities = $query->paginate($perPage);

            $stateIds = Activity::distinct()->pluck('state_id')->filter()->values();
            $cityIds = Activity::distinct()->pluck('city_id')->filter()->values();

            $states = State::whereIn('id', $stateIds)->select('id', 'country_id', 'name')->orderBy('name')->get();
            $cities = City::whereIn('id', $cityIds)->select('id', 'state_id', 'name')->orderBy('name')->get();

            return response()->json([
                'status' => true,
                'data' => $activities,
                'location_data' => [
                    'states' => $states,
                    'cities' => $cities,
                ],
            ], 200);


        } catch (Throwable $e) {

            Log::error('Failed to fetch activity list', [
                'error' => $e->getMessage(),
            ]);


            return response()->json([
                'status' => false,
                'message' => 'Failed to fetch activity list.',
            ], 500);
        }
    }


    // activity transfer will be handled here
       public function listTransfers(Request $request)
    {
        try {
            $validated = $request->validate([
                'activity_id' => 'sometimes|integer|exists:activities,id',
                'page' => 'sometimes|integer|min:1',
            ]);

            $query = ActivityTransfer::with('activity')
                ->latest();

            if ($request->filled('activity_id')) {
                $query->where('activity_id', $validated['activity_id']);
            }

            $transfers = $query->paginate(10);

            return response()->json([
                'status' => true,
                'data' => $transfers,
            ], 200);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (Throwable $e) {
            Log::error('Failed to fetch activity transfers', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to fetch activity transfers.',
            ], 500);
        }
    }

    public function storeTransfer(Request $request)
    {
        try {

            $validated = $request->validate([
                'activity_id' =>
                    'required|integer|exists:activities,id',

                'name' =>
                    'required|string|max:255',

                'transfer_type' =>
                    'required|in:shared,private',

                'transfer_duration' =>
                    'required|numeric|min:0.1',

                'transfer_duration_unit' =>
                    'required|in:minutes,hours',

                'transfer_price' =>
                    'required|numeric|min:0',

                'pickup_type' =>
                    'nullable|string|max:255',

                'pickup_description' =>
                    'nullable|string',

                'status' =>
                    'nullable|in:active,inactive',
            ]);


            $transfer = ActivityTransfer::create(
                $validated
            );


            return response()->json([
                'status' => true,
                'message' => 'Activity transfer created successfully.',
                'data' => $transfer,
            ], 201);


        } catch (ValidationException $e) {

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);


        } catch (Throwable $e) {

            Log::error('Failed to create activity transfer', [
                'error' => $e->getMessage(),
            ]);


            return response()->json([
                'status' => false,
                'message' => 'Failed to create activity transfer.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function bulkStoreStream(Request $request)
    {
        $validated = $request->validate([
            'country_id' => 'required|exists:countries,id',
            'state_id' => 'required|exists:states,id',
            'city_id' => 'required|exists:cities,id',
            'activities' => 'required|array|min:1',
            'activities.*.name' => 'required|string|max:255',
            'activities.*.category' => 'nullable|string|max:100',
            'activities.*.description' => 'nullable|string',
            'activities.*.duration' => 'nullable|integer|min:1',
            'activities.*.duration_unit' => 'nullable|in:minutes,hours,days',
            'activities.*.start_time' => 'nullable|date_format:H:i',
            'activities.*.end_time' => 'nullable|date_format:H:i',
            'activities.*.base_price' => 'required|numeric|min:0',
            'activities.*.transfers' => 'nullable|array',
            'activities.*.transfers.*.name' => 'required|string|max:255',
            'activities.*.transfers.*.transfer_type' => 'required|in:shared,private',
            'activities.*.transfers.*.transfer_duration' => 'nullable|integer|min:1',
            'activities.*.transfers.*.transfer_duration_unit' => 'nullable|in:minutes,hours',
            'activities.*.transfers.*.transfer_price' => 'required|numeric|min:0',
            'activities.*.transfers.*.pickup_type' => 'required|in:hotel_pickup,meeting_point,airport',
            'activities.*.transfers.*.pickup_description' => 'nullable|string',
        ]);

        return response()->stream(function () use ($validated) {
            $emit = function (array $payload) {
                echo 'data: ' . json_encode($payload) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                @flush();
            };

            try {
                $total = count($validated['activities']);
                $emit([
                    'step' => 'start',
                    'status' => 'processing',
                    'message' => "Starting atomic bulk import for {$total} activity(s)...",
                ]);

                $activityCount = 0;
                $transferCount = 0;

                DB::transaction(function () use ($validated, $emit, &$activityCount, &$transferCount) {
                    foreach ($validated['activities'] as $idx => $act) {
                        $num = $idx + 1;
                        $activity = Activity::updateOrCreate(
                            [
                                'city_id' => $validated['city_id'],
                                'name' => trim($act['name']),
                            ],
                            [
                                'country_id' => $validated['country_id'],
                                'state_id' => $validated['state_id'],
                                'category' => $act['category'] ?? 'Sightseeing',
                                'description' => $act['description'] ?? null,
                                'duration' => $act['duration'] ?? 1,
                                'duration_unit' => $act['duration_unit'] ?? 'hours',
                                'start_time' => $act['start_time'] ?? null,
                                'end_time' => $act['end_time'] ?? null,
                                'base_price' => $act['base_price'],
                                'status' => 'active',
                            ]
                        );
                        $activityCount++;

                        $transfers = $act['transfers'] ?? [];
                        $trSavedForAct = 0;
                        foreach ($transfers as $tr) {
                            ActivityTransfer::updateOrCreate(
                                [
                                    'activity_id' => $activity->id,
                                    'name' => trim($tr['name']),
                                ],
                                [
                                    'transfer_type' => $tr['transfer_type'],
                                    'transfer_duration' => $tr['transfer_duration'] ?? null,
                                    'transfer_duration_unit' => $tr['transfer_duration_unit'] ?? 'minutes',
                                    'transfer_price' => $tr['transfer_price'],
                                    'pickup_type' => $tr['pickup_type'],
                                    'pickup_description' => $tr['pickup_description'] ?? null,
                                    'status' => 'active',
                                ]
                            );
                            $transferCount++;
                            $trSavedForAct++;
                        }

                        $emit([
                            'step' => "activity_{$num}",
                            'status' => 'done',
                            'message' => "[{$num}] Saved \"{$activity->name}\" with {$trSavedForAct} transfer(s).",
                        ]);
                    }
                });

                $emit([
                    'step' => 'complete',
                    'status' => 'done',
                    'message' => "Bulk import complete! {$activityCount} activity(s) & {$transferCount} transfer(s) saved.",
                    'activities_count' => $activityCount,
                    'transfers_count' => $transferCount,
                ]);
            } catch (Throwable $e) {
                Log::error('Bulk activity stream failed', [
                    'error' => $e->getMessage(),
                ]);

                $emit([
                    'step' => 'error',
                    'status' => 'error',
                    'message' => 'Bulk import failed (rolled back): ' . $e->getMessage(),
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function destroy($id)
    {
        try {
            $activity = Activity::find($id);
            if (!$activity) {
                return response()->json([
                    'status' => false,
                    'message' => 'Activity not found.',
                ], 404);
            }

            DB::transaction(function () use ($activity) {
                $activity->activityTransfers()->delete();
                $activity->delete();
            });

            return response()->json([
                'status' => true,
                'message' => 'Activity and its transfers deleted successfully.',
            ], 200);
        } catch (Throwable $e) {
            Log::error('Failed to delete activity', [
                'activity_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to delete activity.',
            ], 500);
        }
    }

    public function updateTransfer(Request $request, $id)
    {
        try {
            $transfer = ActivityTransfer::find($id);
            if (!$transfer) {
                return response()->json([
                    'status' => false,
                    'message' => 'Activity transfer not found.',
                ], 404);
            }

            $validated = $request->validate([
                'name' => 'sometimes|string|max:255',
                'transfer_type' => 'sometimes|in:shared,private',
                'transfer_duration' => 'sometimes|nullable|numeric|min:0.1',
                'transfer_duration_unit' => 'sometimes|in:minutes,hours',
                'transfer_price' => 'sometimes|numeric|min:0',
                'pickup_type' => 'sometimes|nullable|string|max:255',
                'pickup_description' => 'sometimes|nullable|string',
                'status' => 'sometimes|in:active,inactive',
            ]);

            $transfer->update($validated);

            return response()->json([
                'status' => true,
                'message' => 'Activity transfer updated successfully.',
                'data' => $transfer->fresh(),
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Throwable $e) {
            Log::error('Failed to update activity transfer', [
                'transfer_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to update activity transfer.',
            ], 500);
        }
    }

    public function destroyTransfer($id)
    {
        try {
            $transfer = ActivityTransfer::find($id);
            if (!$transfer) {
                return response()->json([
                    'status' => false,
                    'message' => 'Activity transfer not found.',
                ], 404);
            }

            $transfer->delete();

            return response()->json([
                'status' => true,
                'message' => 'Activity transfer deleted successfully.',
            ], 200);
        } catch (Throwable $e) {
            Log::error('Failed to delete activity transfer', [
                'transfer_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to delete activity transfer.',
            ], 500);
        }
    }
}