<?php

use App\Http\Controllers\Activity\ActivityController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Amenity\AmenityController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Location\CityController;
use App\Http\Controllers\Location\CountryController;
use App\Http\Controllers\Images\ImageController;
use App\Http\Controllers\Location\StateController;
use App\Http\Controllers\PropAmenityConfig\PropertyAmenityConfigController;
use App\Http\Controllers\Property\PropertyController;
use App\Http\Controllers\RoomConfiguration\RoomConfigurationController;
use App\Http\Controllers\Rooms\RoomController;
use App\Http\Controllers\RoomType\RoomTypeController;
use App\Http\Controllers\Vehicle\VehicleController;
use App\Http\Middleware\CheckAdmin;
use App\Http\Middleware\HotelAdminCheck;
use App\Http\Middleware\VehicleAdminCheck;
use Illuminate\Support\Facades\Route;







Route::get('/public/activities', [ActivityController::class, 'list']);
Route::get('/public/cities', [\App\Http\Controllers\PublicCatalogController::class, 'cities']);

Route::post('/register',[AuthController::class, 'register']);
Route::post('/login',[AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::post('/razorpay/webhook', [\App\Http\Controllers\RazorpayController::class, 'webhook']);


Route::prefix('admin')
    ->middleware(['auth:sanctum', CheckAdmin::class])
    ->group(function () {
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users', [AdminUserController::class, 'store']);
        Route::put('/users/{id}', [AdminUserController::class, 'update']);
        Route::delete('/users/{id}', [AdminUserController::class, 'destroy']);
        Route::get('/hotel-admins/search', [AdminUserController::class, 'searchHotelAdmins']);
        Route::get('/hotel-admins/list', [AdminUserController::class, 'hotelAdminList']);
        Route::get('/vehicle-admins/list',[AdminUserController::class, 'vehicleAdminList']);
        
        Route::post('/countries', [CountryController::class, 'store']);
        Route::patch('/countries/{id}', [CountryController::class, 'update']);
        Route::delete('/countries/{id}', [CountryController::class, 'destroy']);
        Route::get('/countries', [CountryController::class, 'index']);

        Route::post('/states', [StateController::class, 'store']);
        Route::patch('/states/{id}', [StateController::class, 'update']);
        Route::delete('/states/{id}', [StateController::class, 'destroy']);
        Route::get('/states', [StateController::class, 'index']);
        Route::get('/states/options', [StateController::class, 'options']);

        Route::post('/cities', [CityController::class, 'store']);
        Route::patch('/cities/{id}', [CityController::class, 'update']);
        Route::delete('/cities/{id}', [CityController::class, 'destroy']);
        Route::get('/cities', [CityController::class, 'index']);
        Route::get('/cities/options', [CityController::class, 'options']);

        Route::post('/rooms', [RoomController::class, 'store']);
        Route::patch('/rooms/{id}', [RoomController::class, 'update']);
        Route::get('/room-types/for-rooms', [RoomController::class, 'roomTypesForRooms']); // search
        Route::get('/room-types/list', [RoomTypeController::class, 'roomTypeList']); // list
        Route::get('/rooms/list', [RoomController::class, 'list']); // room list
        Route::get('/rooms/availability', [RoomController::class, 'availability']); // room availability

        Route::get('/properties/options', [PropertyController::class, 'options']); // admin property options
        
        Route::get('/vehicles/availability', [VehicleController::class, 'availability']); // vehicle availability
        Route::post('/vehicles/booking-requests', [\App\Http\Controllers\Vehicle\VehicleBookingRequestController::class, 'store']);
        Route::get('/vehicles/booking-requests/status', [\App\Http\Controllers\Vehicle\VehicleBookingRequestController::class, 'indexForMainAdmin']);
        Route::patch('/vehicles/booking-requests/{id}/cancel', [\App\Http\Controllers\Vehicle\VehicleBookingRequestController::class, 'cancelByMainAdmin']);

        // Global Partial Payment Settings & Follow-ups
        Route::patch('/payment-settings', [\App\Http\Controllers\PaymentSettingController::class, 'update']);
        Route::get('/payment-followups', [\App\Http\Controllers\PaymentSettingController::class, 'followups']);
        Route::patch('/payment-followups/{id}/record-payment', [\App\Http\Controllers\PaymentSettingController::class, 'recordPayment']);
        Route::patch('/payment-followups/{id}/mark-paid', [\App\Http\Controllers\PaymentSettingController::class, 'markPaid']);
        Route::patch('/bookings/{id}/status', [\App\Http\Controllers\BookingManagementController::class, 'updateStatus']);
        Route::delete('/bookings/{id}', [\App\Http\Controllers\BookingManagementController::class, 'destroy']);
        Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'adminDashboard']);
    });

    // Notifications (Available to all authenticated users)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index']);
        Route::patch('/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead']);
        Route::patch('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead']);

        // Dynamic Proposal Builder & Checkout
        Route::get('/payment-settings', [\App\Http\Controllers\PaymentSettingController::class, 'show']);
        Route::get('/proposals/city-catalog', [\App\Http\Controllers\ProposalController::class, 'cityCatalog']);
        Route::get('/proposals', [\App\Http\Controllers\ProposalController::class, 'index']);
        Route::post('/proposals', [\App\Http\Controllers\ProposalController::class, 'store']);
        Route::get('/proposals/{id}', [\App\Http\Controllers\ProposalController::class, 'show']);
        Route::patch('/proposals/{id}/markup', [\App\Http\Controllers\ProposalController::class, 'updateMarkup']);
        Route::post('/proposals/{id}/book', [\App\Http\Controllers\ProposalController::class, 'book']);
        Route::delete('/proposals/{id}', [\App\Http\Controllers\ProposalController::class, 'destroy']);

        // Razorpay Checkout
        Route::post('/razorpay/create-order', [\App\Http\Controllers\RazorpayController::class, 'createOrder']);
        Route::post('/razorpay/verify-payment', [\App\Http\Controllers\RazorpayController::class, 'verifyPayment']);

        // Bookings Overview & Agent Dashboard
        Route::get('/bookings', [\App\Http\Controllers\BookingManagementController::class, 'index']);
        Route::get('/agent/dashboard', [\App\Http\Controllers\BookingManagementController::class, 'agentDashboard']);
    });



Route::prefix('hotel')
    ->middleware(['auth:sanctum', HotelAdminCheck::class])
    ->group(function () {

        Route::post('/properties', [PropertyController::class, 'store']);
        Route::post('/properties/wizard-stream', [PropertyController::class, 'storeWizardStream']);
        Route::post('/properties/bulk-stream', [PropertyController::class, 'bulkStoreStream']);
        Route::patch('/properties/{id}', [PropertyController::class, 'update']);
        Route::get('/properties/options', [PropertyController::class, 'options']);
        Route::get('/properties/room-types', [PropertyController::class, 'propertiesForRoomType']);       
     
        Route::post('/room-types', [RoomTypeController::class, 'store']);
        Route::patch('/room-types/{id}', [RoomTypeController::class, 'update']);
        Route::get('/room-types/list', [RoomTypeController::class, 'list']);

        Route::post('/amenities', [AmenityController::class, 'store']);
        Route::patch('/amenities/{id}', [AmenityController::class, 'update']);
        Route::get('/amenities', [AmenityController::class, 'index']);

        Route::get('/properties/for-amenities', [PropertyController::class, 'propertiesForAmenities']);
        Route::get('/room-types/for-amenities', [PropertyController::class, 'roomTypesForAmenities']);

        Route::post('/amenity-configs', [PropertyAmenityConfigController::class, 'store']);
        Route::patch('/amenity-configs/{id}', [PropertyAmenityConfigController::class, 'update']);
        Route::get('/properties/{id}/amenities', [PropertyAmenityConfigController::class, 'existingPropertyAmenities']);
        // using the same controller to get existing amenities for a room type
        Route::get('/room-types/{id}/amenities',[PropertyAmenityConfigController::class, 'existingRoomTypeAmenities']);
        Route::delete('/amenity-configs/{id}', [PropertyAmenityConfigController::class, 'destroy']);

        Route::post('/room-configurations', [RoomConfigurationController::class, 'store']);
        Route::patch('/room-configurations/{id}', [RoomConfigurationController::class, 'update']);
        Route::get('/room-configurations/list',[RoomConfigurationController::class, 'list']);

        Route::get('/properties/for-room-configuration', [PropertyController::class, 'propertiesForRoomConfiguration']);
        Route::get('/properties/{id}/room-types/for-configuration',[RoomTypeController::class, 'roomTypesForConfiguration']);

        Route::get('/properties/{id}', [PropertyController::class, 'show']);
        Route::get('/room-types/{id}', [RoomTypeController::class, 'show']);

        // Room Busy Schedules
        Route::get('/mark-busy/my-properties', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'myProperties']);
        Route::get('/mark-busy/properties/{id}/room-types', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'roomTypesForProperty']);
        Route::get('/mark-busy/room-types/{id}/rooms', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'roomsForRoomType']);
        Route::get('/room-busy-schedules', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'index']);
        Route::post('/room-busy-schedules', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'store']);
        Route::patch('/room-busy-schedules/{id}', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'update']);
        Route::delete('/room-busy-schedules/{id}', [\App\Http\Controllers\Hotel\RoomBusyScheduleController::class, 'destroy']);
        Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'hotelDashboard']);
});


Route::prefix('vehicle')
    ->middleware(['auth:sanctum', VehicleAdminCheck::class])
    ->group(function () {
     
    Route::post('/',[VehicleController::class, 'store']);
    Route::post('/bulk-stream', [VehicleController::class, 'bulkStoreStream']);
    Route::get('/list',[VehicleController::class, 'list']);
    
    Route::get('/busy-schedules', [\App\Http\Controllers\VehicleBusyScheduleController::class, 'index']);
    Route::post('/mark-busy', [\App\Http\Controllers\VehicleBusyScheduleController::class, 'store']);
    Route::patch('/busy-schedules/{id}', [\App\Http\Controllers\VehicleBusyScheduleController::class, 'update']);
    Route::delete('/busy-schedules/{id}', [\App\Http\Controllers\VehicleBusyScheduleController::class, 'destroy']);

    Route::get('/booking-requests', [\App\Http\Controllers\Vehicle\VehicleBookingRequestController::class, 'indexForVehicleAdmin']);
    Route::patch('/booking-requests/{id}/status', [\App\Http\Controllers\Vehicle\VehicleBookingRequestController::class, 'updateStatus']);
    Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'vehicleDashboard']);

    Route::patch('/{id}',[VehicleController::class, 'update']);
    Route::delete('/{id}',[VehicleController::class, 'destroy']);
});


Route::prefix('activity')
    ->middleware(['auth:sanctum', CheckAdmin::class]) 
    ->group(function () {
    
    Route::post('/', [ActivityController::class, 'store']);
    Route::post('/bulk-stream', [ActivityController::class, 'bulkStoreStream']);
    Route::get('/list', [ActivityController::class, 'list']);
    Route::patch('/{id}', [ActivityController::class, 'update']);
    Route::delete('/{id}', [ActivityController::class, 'destroy']);

      // Activity Transfers
    Route::get('/transfers', [ActivityController::class, 'listTransfers']);
    Route::post('/transfers', [ActivityController::class, 'storeTransfer']);
    Route::patch('/transfers/{id}', [ActivityController::class, 'updateTransfer']);
    Route::delete('/transfers/{id}', [ActivityController::class, 'destroyTransfer']);
    
});

Route::prefix('images')
    ->middleware(['auth:sanctum', HotelAdminCheck::class])
    ->group(function () {

      Route::get('/', [ImageController::class, 'index']);
      Route::post('/', [ImageController::class, 'store']);
      Route::patch('/{id}/primary', [ImageController::class, 'setPrimary']);
      Route::delete('/{id}', [ImageController::class, 'destroy']);

});
