<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Country;
use App\Models\Property;
use App\Models\Room;
use App\Models\RoomConfiguration;
use App\Models\RoomType;
use App\Models\State;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PropertyController extends Controller
{
    protected function propertyRules(): array
    {
        return [
            'hotel_admin_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where(fn ($query) => $query->where('role', 'hotel_admin')),
            ],

            'name' => 'required|string|max:255',
            'type' => 'required|string|max:255',
            'star_rating' => 'nullable|integer|min:1|max:5',
            'description' => 'nullable|string',

            'country_id' => 'required|integer|exists:countries,id',
            'state_id' => 'nullable|integer|exists:states,id',
            'city_id' => 'required|integer|exists:cities,id',

            'address' => 'nullable|string',
            'postal_code' => 'required|string|max:50',

            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',

            'phone' => 'required|string|max:50',
            'alternative_phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',

            'status' => 'nullable|string|max:50',
        ];
    }

    protected function propertyUpdateRules(): array
    {
        return [
            'hotel_admin_id' => [
                'sometimes',
                'integer',
                Rule::exists('users', 'id')
                    ->where(fn ($query) => $query->where('role', 'hotel_admin')),
            ],

            'name' => 'sometimes|string|max:255',
            'type' => 'sometimes|string|max:255',
            'star_rating' => 'sometimes|nullable|integer|min:1|max:5',
            'description' => 'sometimes|nullable|string',

            'country_id' => 'sometimes|integer|exists:countries,id',
            'state_id' => 'sometimes|nullable|integer|exists:states,id',
            'city_id' => 'sometimes|integer|exists:cities,id',

            'address' => 'sometimes|nullable|string',
            'postal_code' => 'sometimes|string|max:50',

            'latitude' => 'sometimes|nullable|numeric|between:-90,90',
            'longitude' => 'sometimes|nullable|numeric|between:-180,180',

            'phone' => 'sometimes|string|max:50',
            'alternative_phone' => 'sometimes|nullable|string|max:50',
            'email' => 'sometimes|nullable|email|max:255',
            'website' => 'sometimes|nullable|string|max:255',

            'status' => 'sometimes|nullable|in:active,inactive',
        ];
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate($this->propertyRules());

            $existingProperty = Property::where(
                'phone',
                $validated['phone']
            )->first();

            if ($existingProperty) {
                return response()->json([
                    'status' => false,
                    'message' => 'A property with this phone number already exists.',
                ], 409);
            }

            $property = Property::create($validated);

            return response()->json([
                'status' => true,
                'message' => 'Property created successfully.',
                'data' => $property,
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (Throwable $e) {
            Log::error('Failed to create property', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to create property.',
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $property = Property::find($id);

            if (!$property) {
                return response()->json([
                    'status' => false,
                    'message' => 'Property not found.',
                ], 404);
            }

            $validated = $request->validate(
                $this->propertyUpdateRules()
            );

            $property->update($validated);

            return response()->json([
                'status' => true,
                'message' => 'Property updated successfully.',
                'data' => $property->fresh(),
            ], 200);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (Throwable $e) {
            Log::error('Failed to update property', [
                'property_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to update property.',
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $property = Property::with([
                'country',
                'state',
                'city',
                'images',
                'roomTypes.roomConfigurations',
                'roomTypes.images',
                'roomTypes.rooms' => function ($q) {
                    $q->orderBy('room_no')->with([
                        'busySchedules' => function ($sq) {
                            $sq->where('end_date', '>=', now()->toDateString())
                                ->orderBy('start_date');
                        },
                    ]);
                },
            ])->find($id);

            if (!$property) {
                return response()->json([
                    'status' => false,
                    'message' => 'Property not found.',
                ], 404);
            }

            return response()->json([
                'status' => true,
                'data' => $property,
            ], 200);

        } catch (Throwable $e) {

            Log::error('Failed to fetch property details', [
                'property_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to fetch property details.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function options(Request $request)
    {
        try {
            $query = Property::query()
                ->with(['primaryImage', 'hotelAdmin:id,name,email'])
                ->withCount('roomTypes');

            if ($request->filled('hotel_admin_id')) {
                $query->where(
                    'hotel_admin_id',
                    $request->integer('hotel_admin_id')
                );
            }

            if ($request->filled('state_id')) {
                $query->where(
                    'state_id',
                    $request->integer('state_id')
                );
            }

            if ($request->filled('city_id')) {
                $query->where(
                    'city_id',
                    $request->integer('city_id')
                );
            }

            $properties = $query
                ->orderBy('name')
                ->get();

            $countryIds = $properties
                ->pluck('country_id')
                ->filter()
                ->unique()
                ->values();

            $stateIds = $properties
                ->pluck('state_id')
                ->filter()
                ->unique()
                ->values();

            $cityIds = $properties
                ->pluck('city_id')
                ->filter()
                ->unique()
                ->values();

            $countries = Country::whereIn('id', $countryIds)
                ->select('id', 'name')
                ->orderBy('name')
                ->get();

            $states = State::whereIn('id', $stateIds)
                ->select('id', 'country_id', 'name')
                ->orderBy('name')
                ->get();

            $cities = City::whereIn('id', $cityIds)
                ->select('id', 'state_id', 'name')
                ->orderBy('name')
                ->get();

            return response()->json([
                'status' => true,
                'data' => $properties,
                'location_data' => [
                    'countries' => $countries,
                    'states' => $states,
                    'cities' => $cities,
                ],
            ], 200);

        } catch (Throwable $e) {

            Log::error('Failed to fetch property options', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to fetch property options.',
            ], 500);
        }
    }

    // using property_id in roomType table
    public function propertiesForRoomType(Request $request)
    {
        try {
            $query = trim($request->query('query', ''));

            if (strlen($query) < 3) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please enter at least 3 characters to search.',
                ], 422);
            }

            $properties = Property::with([
                'country:id,name',
                'city:id,name',
                'hotelAdmin:id,name,phone,email',
            ])
            ->where('status', 'active')
            ->where(function ($queryBuilder) use ($query) {

                $queryBuilder
                    ->where('name', 'like', $query . '%')
                    ->orWhereHas('hotelAdmin', function ($adminQuery) use ($query) {

                        $adminQuery
                            ->where('phone', 'like', $query . '%')
                            ->orWhere('email', 'like', $query . '%');

                    });

            })
            ->latest()
            ->limit(10)
            ->get();

            return response()->json([
                'status' => true,
                'data' => $properties,
            ], 200);

        } catch (Throwable $e) {
            Log::error('Failed to search properties for room type', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to search properties.',
            ], 500);
        }
    }

    // using property_id to assign amenities to a property
    public function propertiesForAmenities(Request $request)
    {
        try {
            $query = trim($request->query('query', ''));

            if (strlen($query) < 3) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please enter at least 3 characters to search.',
                ], 422);
            }

            $properties = Property::with([
                'country:id,name',
                'city:id,name',
                'hotelAdmin:id,name,phone,email',
            ])
            ->where('status', 'active')
            ->where(function ($queryBuilder) use ($query) {

                $queryBuilder
                    ->where('name', 'like', $query . '%')
                    ->orWhereHas('hotelAdmin', function ($adminQuery) use ($query) {

                        $adminQuery
                            ->where('phone', 'like', $query . '%')
                            ->orWhere('email', 'like', $query . '%');

                    });
            })
            ->latest()
            ->limit(10)
            ->get();

            return response()->json([
                'status' => true,
                'data' => $properties,
            ], 200);

        } catch (Throwable $e) {

            Log::error('Failed to search properties for amenities', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to search properties.',
            ], 500);
        }
    }

     // using room type ID to assign amenities to a room type
    public function roomTypesForAmenities(Request $request)
    {
        try {
            $query = trim($request->query('query', ''));

            if (strlen($query) < 3) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please enter at least 3 characters to search.',
                ], 422);
            }

            $roomTypes = RoomType::with([
                'property:id,name,country_id,city_id',
                'property.country:id,name',
                'property.city:id,name',
                'property.hotelAdmin:id,name,phone,email',
            ])
            ->where(function ($queryBuilder) use ($query) {

                $queryBuilder
                    ->where('name', 'like', $query . '%')
                    ->orWhereHas('property', function ($propertyQuery) use ($query) {

                        $propertyQuery->where(
                            'name',
                            'like',
                            $query . '%'
                        );

                    });

            })
            ->latest()
            ->limit(10)
            ->get();

            return response()->json([
                'status' => true,
                'data' => $roomTypes,
            ], 200);

        } catch (Throwable $e) {

            Log::error('Failed to search room types for amenities', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to search room types.',
            ], 500);
        }
    }

    // using property_id to find room types for room configuration.
    public function propertiesForRoomConfiguration(Request $request)
    {
        try {

            $query = trim($request->query('query', ''));

            if (strlen($query) < 3) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please enter at least 3 characters to search.',
                ], 422);
            }

            $user = Auth::user();

            $properties = Property::with([
                'country:id,name',
                'city:id,name',
                'hotelAdmin:id,name,phone',
            ])
            ->where('status', 'active')
            ->where(function ($queryBuilder) use ($query) {

                $queryBuilder
                    ->where('name', 'like', $query . '%')
                    ->orWhereHas('hotelAdmin', function ($adminQuery) use ($query) {

                        $adminQuery
                            ->where('phone', 'like', $query . '%')
                            ->orWhere('email', 'like', $query . '%');

                    });

            });


            if ($user->role === 'hotel_admin') {

                $properties->where(
                    'hotel_admin_id',
                    $user->id
                );
            }


            $properties = $properties
                ->latest()
                ->limit(10)
                ->get();


            return response()->json([
                'status' => true,
                'data' => $properties,
            ], 200);

        } catch (Throwable $e) {

            Log::error('Failed to search properties for room configuration', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to search properties.',
            ], 500);
        }
    }

    /**
     * Create Property + RoomTypes + RoomConfigurations + Rooms atomically with SSE progress updates.
     */
    public function storeWizardStream(Request $request)
    {
        $validated = $request->validate([
            'hotel_admin_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'hotel_admin')],
            'country_id' => 'required|integer|exists:countries,id',
            'state_id' => 'required|integer|exists:states,id',
            'city_id' => 'required|integer|exists:cities,id',
            'name' => 'required|string|max:255',
            'type' => 'required|string|max:100',
            'star_rating' => 'nullable|integer|min:1|max:5',
            'phone' => 'required|string|max:50|unique:properties,phone',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string',
            'description' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
            'room_types' => 'nullable|array',
            'room_types.*.name' => 'required|string|max:255',
            'room_types.*.type' => 'required|string|max:255',
            'room_types.*.max_adults' => 'required|integer|min:1',
            'room_types.*.max_children' => 'nullable|integer|min:0',
            'room_types.*.base_price' => 'nullable|numeric|min:0',
            'room_types.*.on_season_rate' => 'nullable|numeric|min:0',
            'room_types.*.agent_discount_type' => 'nullable|in:percentage,flat',
            'room_types.*.agent_discount_value' => 'nullable|numeric|min:0',
            'room_types.*.description' => 'nullable|string',
            'room_types.*.configurations' => 'nullable|array',
            'room_types.*.configurations.*.type' => 'required|string|max:50',
            'room_types.*.configurations.*.name' => 'required|string|max:150',
            'room_types.*.configurations.*.meal_code' => 'nullable|string|max:10',
            'room_types.*.configurations.*.extra_price' => 'nullable|numeric|min:0',
            'room_types.*.configurations.*.on_season_price' => 'nullable|numeric|min:0',
            'room_types.*.rooms' => 'nullable|array',
            'room_types.*.rooms.*' => 'required|string|max:100',
        ]);

        return response()->stream(function () use ($validated) {
            $emit = function (array $payload) {
                echo 'data: ' . json_encode($payload) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };

            try {
                DB::transaction(function () use ($validated, $emit) {
                    $emit(['step' => 'property', 'status' => 'running', 'message' => 'Creating property...']);

                    $property = Property::create([
                        'hotel_admin_id' => $validated['hotel_admin_id'],
                        'country_id' => $validated['country_id'],
                        'state_id' => $validated['state_id'],
                        'city_id' => $validated['city_id'],
                        'name' => $validated['name'],
                        'type' => $validated['type'],
                        'star_rating' => $validated['star_rating'] ?? null,
                        'phone' => $validated['phone'],
                        'email' => $validated['email'] ?? null,
                        'address' => $validated['address'] ?? null,
                        'description' => $validated['description'] ?? null,
                        'status' => $validated['status'] ?? 'active',
                    ]);

                    $emit([
                        'step' => 'property',
                        'status' => 'done',
                        'message' => "Property \"{$property->name}\" created.",
                        'property_id' => $property->id,
                    ]);

                    $roomTypesInput = $validated['room_types'] ?? [];
                    if (count($roomTypesInput) > 0) {
                        $emit(['step' => 'room_types', 'status' => 'running', 'message' => 'Creating room types...']);
                        $createdRoomTypes = [];

                        foreach ($roomTypesInput as $rtData) {
                            $adults = (int) $rtData['max_adults'];
                            $children = (int) ($rtData['max_children'] ?? 0);

                            $rt = RoomType::create([
                                'property_id' => $property->id,
                                'name' => $rtData['name'],
                                'type' => RoomType::normalizeCategory($rtData['type']),
                                'bedroom' => 1,
                                'max_adults' => $adults,
                                'max_children' => $children,
                                'max_occupancy' => $adults + $children,
                                'base_price' => $rtData['base_price'] ?? null,
                                'on_season_rate' => $rtData['on_season_rate'] ?? null,
                                'agent_discount_type' => $rtData['agent_discount_type'] ?? null,
                                'agent_discount_value' => $rtData['agent_discount_value'] ?? null,
                                'description' => $rtData['description'] ?? null,
                                'status' => 'active',
                            ]);

                            $createdRoomTypes[] = ['model' => $rt, 'data' => $rtData];
                        }

                        $emit([
                            'step' => 'room_types',
                            'status' => 'done',
                            'message' => count($createdRoomTypes) . ' room type(s) created.',
                        ]);

                        $emit(['step' => 'configs', 'status' => 'running', 'message' => 'Applying meal & bed configurations...']);
                        $configCount = 0;

                        foreach ($createdRoomTypes as $item) {
                            foreach ($item['data']['configurations'] ?? [] as $cfg) {
                                RoomConfiguration::create([
                                    'room_type_id' => $item['model']->id,
                                    'type' => $cfg['type'],
                                    'name' => $cfg['name'],
                                    'meal_code' => $cfg['meal_code'] ?? null,
                                    'extra_price' => $cfg['extra_price'] ?? 0,
                                    'on_season_price' => $cfg['on_season_price'] ?? ($cfg['extra_price'] ?? null),
                                    'status' => 'active',
                                ]);
                                $configCount++;
                            }
                        }

                        $emit([
                            'step' => 'configs',
                            'status' => 'done',
                            'message' => "{$configCount} meal & bed configuration(s) created.",
                        ]);

                        $emit(['step' => 'rooms', 'status' => 'running', 'message' => 'Creating rooms...']);
                        $roomCount = 0;

                        foreach ($createdRoomTypes as $item) {
                            foreach ($item['data']['rooms'] ?? [] as $roomNo) {
                                $cleanNo = trim($roomNo);
                                if ($cleanNo === '') {
                                    continue;
                                }
                                Room::create([
                                    'room_type_id' => $item['model']->id,
                                    'room_no' => $cleanNo,
                                    'status' => 'active',
                                ]);
                                $roomCount++;
                            }
                        }

                        $emit([
                            'step' => 'rooms',
                            'status' => 'done',
                            'message' => "{$roomCount} room(s) created.",
                        ]);
                    }

                    $emit([
                        'step' => 'complete',
                        'status' => 'done',
                        'message' => 'All done! Property is ready.',
                        'property_id' => $property->id,
                    ]);
                });
            } catch (Throwable $e) {
                Log::error('Wizard stream creation failed: ' . $e->getMessage());
                $emit([
                    'step' => 'error',
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Bulk import properties + auto-create hotel_admin users (password: secret123) with SSE progress.
     */
    public function bulkStoreStream(Request $request)
    {
        $validated = $request->validate([
            'country_id' => 'required|integer|exists:countries,id',
            'state_id' => 'required|integer|exists:states,id',
            'city_id' => 'required|integer|exists:cities,id',
            'hotels' => 'required|array|min:1',
            'hotels.*.name' => 'required|string|max:255',
            'hotels.*.type' => 'nullable|string|max:100',
            'hotels.*.star_rating' => 'nullable|integer|min:1|max:5',
            'hotels.*.phone' => 'nullable|string|max:50',
            'hotels.*.email' => 'nullable|string|max:255',
            'hotels.*.address' => 'nullable|string',
            'hotels.*.description' => 'nullable|string',
            'hotels.*.room_types' => 'nullable|array',
            'hotels.*.room_types.*.name' => 'required|string|max:255',
            'hotels.*.room_types.*.type' => 'nullable|string|max:255',
            'hotels.*.room_types.*.max_adults' => 'nullable|integer|min:1',
            'hotels.*.room_types.*.max_children' => 'nullable|integer|min:0',
            'hotels.*.room_types.*.base_price' => 'nullable|numeric|min:0',
            'hotels.*.room_types.*.on_season_rate' => 'nullable|numeric|min:0',
            'hotels.*.room_types.*.description' => 'nullable|string',
            'hotels.*.room_types.*.configurations' => 'nullable|array',
            'hotels.*.room_types.*.configurations.*.type' => 'required|string|max:50',
            'hotels.*.room_types.*.configurations.*.name' => 'required|string|max:150',
            'hotels.*.room_types.*.configurations.*.meal_code' => 'nullable|string|max:10',
            'hotels.*.room_types.*.configurations.*.extra_price' => 'nullable|numeric|min:0',
            'hotels.*.room_types.*.configurations.*.on_season_price' => 'nullable|numeric|min:0',
            'hotels.*.room_types.*.rooms' => 'nullable|array',
            'hotels.*.room_types.*.rooms.*' => 'required|string|max:100',
        ]);

        return response()->stream(function () use ($validated) {
            $emit = function (array $payload) {
                echo 'data: ' . json_encode($payload) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };

            $total = count($validated['hotels']);
            $hashedPassword = bcrypt('secret123');
            $createdCount = 0;
            $roomTypeCount = 0;

            try {
                DB::transaction(function () use ($validated, $emit, $total, $hashedPassword, &$createdCount, &$roomTypeCount) {
                    foreach ($validated['hotels'] as $index => $hotelData) {
                        $num = $index + 1;
                        $hotelName = trim($hotelData['name']);
                        $emit([
                            'step' => "hotel_{$num}",
                            'status' => 'running',
                            'message' => "[{$num}/{$total}] Importing {$hotelName}...",
                        ]);

                        $email = !empty($hotelData['email']) && strtoupper(trim($hotelData['email'])) !== 'NIL'
                            ? trim($hotelData['email'])
                            : strtolower(preg_replace('/[^a-zA-Z0-9]+/', '', $hotelName)) . '@hotel.local';

                        $phone = !empty($hotelData['phone']) ? trim($hotelData['phone']) : null;

                        $hotelAdmin = User::where('email', $email)
                            ->when($phone, fn ($q) => $q->orWhere('phone', $phone))
                            ->first();

                        if (!$hotelAdmin) {
                            $hotelAdmin = User::create([
                                'name' => $hotelName . ' Admin',
                                'email' => $email,
                                'phone' => $phone,
                                'password' => $hashedPassword,
                                'role' => 'hotel_admin',
                            ]);
                        }

                        $property = Property::updateOrCreate(
                            [
                                'name' => $hotelName,
                                'city_id' => $validated['city_id'],
                            ],
                            [
                                'hotel_admin_id' => $hotelAdmin->id,
                                'country_id' => $validated['country_id'],
                                'state_id' => $validated['state_id'],
                                'type' => $hotelData['type'] ?? 'hotel',
                                'star_rating' => $hotelData['star_rating'] ?? null,
                                'phone' => $phone,
                                'email' => $email,
                                'address' => $hotelData['address'] ?? null,
                                'description' => $hotelData['description'] ?? null,
                                'status' => 'active',
                            ]
                        );
                        $createdCount++;

                        foreach ($hotelData['room_types'] ?? [] as $rtIdx => $rtData) {
                            $adults = (int) ($rtData['max_adults'] ?? 2);
                            $children = (int) ($rtData['max_children'] ?? 2);

                            $rt = RoomType::updateOrCreate(
                                [
                                    'property_id' => $property->id,
                                    'name' => trim($rtData['name']),
                                ],
                                [
                                    'type' => RoomType::normalizeCategory($rtData['type'] ?? $rtData['name']),
                                    'bedroom' => 1,
                                    'max_adults' => $adults,
                                    'max_children' => $children,
                                    'max_occupancy' => $adults + $children,
                                    'base_price' => $rtData['base_price'] ?? null,
                                    'on_season_rate' => $rtData['on_season_rate'] ?? ($rtData['base_price'] ?? null),
                                    'description' => $rtData['description'] ?? null,
                                    'status' => 'active',
                                ]
                            );
                            $roomTypeCount++;

                            foreach ($rtData['configurations'] ?? [] as $cfg) {
                                RoomConfiguration::updateOrCreate(
                                    [
                                        'room_type_id' => $rt->id,
                                        'type' => $cfg['type'],
                                        'name' => $cfg['name'],
                                    ],
                                    [
                                        'meal_code' => $cfg['meal_code'] ?? null,
                                        'extra_price' => $cfg['extra_price'] ?? 0,
                                        'on_season_price' => $cfg['on_season_price'] ?? ($cfg['extra_price'] ?? null),
                                        'status' => 'active',
                                    ]
                                );
                            }

                            $rooms = $rtData['rooms'] ?? [
                                (($rtIdx + 1) * 100 + 1) . '',
                                (($rtIdx + 1) * 100 + 2) . '',
                            ];
                            foreach ($rooms as $roomNo) {
                                $cleanNo = trim((string) $roomNo);
                                if ($cleanNo === '') {
                                    continue;
                                }
                                Room::firstOrCreate(
                                    ['room_type_id' => $rt->id, 'room_no' => $cleanNo],
                                    ['status' => 'active']
                                );
                            }
                        }

                        $emit([
                            'step' => "hotel_{$num}",
                            'status' => 'done',
                            'message' => "[{$num}/{$total}] {$hotelName} imported.",
                        ]);
                    }

                    $emit([
                        'step' => 'complete',
                        'status' => 'done',
                        'message' => "Bulk import complete! {$createdCount} hotel(s) & {$roomTypeCount} room type(s) saved.",
                        'created_count' => $createdCount,
                        'room_type_count' => $roomTypeCount,
                    ]);
                });
            } catch (Throwable $e) {
                Log::error('Bulk property stream failed: ' . $e->getMessage());
                $emit([
                    'step' => 'error',
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

}