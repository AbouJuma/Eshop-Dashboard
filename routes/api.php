<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
// use Modules\Connector\Http\Controllers\Api\ProductController;
use App\Http\Controllers\MobileAPIController;

use App\Http\Controllers\PassportAuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\FeedBackController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\RecordController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\MakeController;
use App\Http\Controllers\Api\OTPController;

use App\Http\Middleware\WithoutLinks;


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('api')->group(function(){
    Route::get('/user', function (Request $request) {return $request->user();});

    // PRODUCTS
    Route::get('/products/categories', [ProductController::class, 'categories']);
        // Route::get('/products/dol-shop', [ProductController::class, 'categories']);

    /** Get DOL SPARE SHOP NJIA YA NG'OMBE products by categories */
    Route::get('/products/dol-shop', [ProductController::class, 'getDolShopProductsByCategories']);
        // Route::get('/products/categories', [ProductController::class, 'getDolShopProductsByCategories']);

    /** Get all business locations */
    Route::get('/locations', [ProductController::class, 'getAllLocations']);
    
    /** Get products by location ID */
    Route::get('/products/location/{location_id}', [ProductController::class, 'getProductsByLocation']);
    
    /** Get products by location name */
    Route::get('/products/location-name/{location_name}', [ProductController::class, 'getProductsByLocationName']);

   


});



// Route::get('/getbooking', [MobileAPIController::class, 'getbooking']);
// Route::get('/deliveries', [MobileAPIController::class, 'deliveries']);
// Route::get('/make', [MobileAPIController::class, 'make']);
// Route::get('/inventory', [MobileAPIController::class, 'inventory']);
// Route::get('/order_eshops', [MobileAPIController::class, 'order_eshops']);
// Route::get('/orders', [MobileAPIController::class, 'orders']);
// Route::get('/product_categories', [MobileAPIController::class, 'product_categories']);
// Route::get('/otps', [MobileAPIController::class, 'otps']);
// Route::get('/products', [MobileAPIController::class, 'products']);
// Route::get('/services', [MobileAPIController::class, 'services']);
// Route::get('/schedules', [MobileAPIController::class, 'schedules']);
// Route::get('/models', [MobileAPIController::class, 'models']);




// the mobile app checks this to know it is online (it works offline and syncs when back)
Route::get('ping', function () {
    return response()->json(['ok' => true, 'time' => now()->toIso8601String()]);
});

// for the uptime monitor (every 5 minutes): "ok" only when Laravel AND the database answer.
// One tiny query, no session; 503 tells the monitor something is wrong even when the site still loads.
Route::get('health', function () {
    try {
        \Illuminate\Support\Facades\DB::select('select 1');

        // sms: whether the Beem keys are loaded (never the keys themselves)
        $sms = config('services.beem.api_key') && config('services.beem.secret_key') ? 'configured' : 'missing';

        return response()->json(['ok' => true, 'db' => 'up', 'sms' => $sms])->header('Cache-Control', 'no-store');
    } catch (\Throwable $e) {
        return response()->json(['ok' => false, 'db' => 'down'], 503)->header('Cache-Control', 'no-store');
    }
})->middleware('throttle:30,1');

// company details printed on invoices / receipts the app makes on the phone (also offline)
Route::get('business-info', function () {
    $business = \App\Business::orderBy('id')->first();
    $location = $business ? \App\BusinessLocation::where('business_id', $business->id)->orderBy('id')->first() : null;

    return response()->json(['success' => true, 'data' => [
        'name' => $business->name ?? 'DADIS ONE STOP',
        'address' => $location ? collect([$location->landmark, $location->city])->filter()->implode(', ') : null,
        'phone' => $location->mobile ?? null,
        'email' => $location->email ?? null,
        'tin' => $business->tax_number_1 ?? null,
        'currency' => 'TZS',
        'android_url' => config('services.app_links.android'),
        'ios_url' => config('services.app_links.ios'),
        'download_url' => config('services.app_links.download'),
    ]]);
});

Route::post('auth', [\App\Http\Controllers\PassportAuthController::class, 'authenticate']);
Route::post('login', [\App\Http\Controllers\PassportAuthController::class, 'login']);

Route::post('otp', [OTPController::class, 'index']);
// Route::post('otp-verify', [OTPController::class, 'verify']);
/** User routes */
Route::apiResource('users', UserController::class);

Route::get('makes', [MakeController::class, 'index']);
Route::post('feedback', [FeedBackController::class, 'send']);
Route::post('delete-account', [UserController::class, 'delete']);

/** Vehicle Routes */
Route::apiResource('vehicles', VehicleController::class);

/** Get Client's Vehicle routes */
Route::get('vehicles/client/{user}', [VehicleController::class, 'clientVehicles']);

/** Service - Bookings routes */
Route::apiResource('booking', BookingController::class);

Route::post('shop-order', [OrderController::class,'store'] );

/** Service routes */
Route::apiResource('services', ServiceController::class);

/** Get all schedules */
Route::apiResource('schedules', ScheduleController::class)->only(['index', 'show']);


/** Get products in their categories */
Route::get('products/categories', [ProductController::class, 'getProductInCategories']);

/** Get products by category */
Route::get('products/categories/{category}', [ProductController::class, 'getProductsByCategory']);

/** Get product by id  */
Route::get('products/{product}', [ProductController::class, 'show']);

/** Product routes */
Route::apiResource('products', ProductController::class);


Route::middleware('withoutlink')->group(function () {
    //all sub services
    Route::post('sub-services', [ServiceController::class, 'subServices']);
    /** Search Routes */
    Route::get('search/sub_services', [ServiceController::class, 'search']);
    

});


Route::middleware(['auth:api', 'withoutlink'])->group(function () {
    //all notifcations
    Route::get('notifications', [UserController::class, 'notifications']);

    /** Delete single notification */
    Route::delete('notifications/{notification}', [UserController::class, 'deleteNotification']);

    /** Question routes */
    Route::apiResource('questions', QuestionController::class);

    /** Records routes */
    Route::apiResource('records', RecordController::class)->only(['index', 'show']);

    /** Order routes */
    Route::apiResource('orders', OrderController::class);
    
    /** Order Satisfied route */
    Route::post('orders/{order}/satisfy', [OrderController::class, 'satisfy']);
    
    /** Order Unsatisfied route */
    Route::post('orders/{order}/unsatisfy', [OrderController::class, 'unsatisfy']);
    
    /** Order Cancel route */
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);

    /** Booking Satisfied route */
    Route::post('booking/{booking}/satisfy', [BookingController::class, 'satisfy']);

    /** Booking Unsatisfied route */
    Route::post('booking/{booking}/unsatisfy', [BookingController::class, 'unsatisfy']);
    
    /** Booking Cancel route */
    Route::post('booking/{booking}/cancel', [BookingController::class, 'cancel']);

    /** Get records by type */
    Route::get('records/type/{type}', [RecordController::class, 'getRecordsByType']);

    /** Cancel record (handles both orders and bookings) */
    Route::post('records/{record}/cancel', [RecordController::class, 'cancel']);
});

Route::middleware('auth:api')->group(function () {
    /** delete record by id */
    Route::delete('records/{record}', [RecordController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Mobile Admin Panel (D-World orders, bookings, car maintenance)
|--------------------------------------------------------------------------
| Portal admins (role Admin#<business_id>) log in with username & password.
*/
Route::prefix('admin')->group(function () {
    Route::post('login', [\App\Http\Controllers\Api\Admin\AdminAuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:api', 'mobile.admin'])->group(function () {
        Route::get('me', [\App\Http\Controllers\Api\Admin\AdminAuthController::class, 'me']);
        Route::post('logout', [\App\Http\Controllers\Api\Admin\AdminAuthController::class, 'logout']);
        Route::post('fcm-token', [\App\Http\Controllers\Api\Admin\AdminAuthController::class, 'updateFcmToken']);

        // Roadside / on-demand service requests
        Route::get('service-requests/poll', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'poll']);
        Route::get('service-requests', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'index']);
        Route::get('service-requests/{id}', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'show']);
        Route::post('service-requests/{id}/accept', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'accept'])->middleware('mobile.admin:roadside.accept');
        Route::post('service-requests/{id}/reject', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'reject']);
        Route::post('service-requests/{id}/status', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'updateStatus']);
        Route::post('service-requests/{id}/cancel', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'cancel']);
        Route::post('service-requests/{id}/location', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'location']);
        Route::get('service-requests/{id}/messages', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'messages']);
        Route::post('service-requests/{id}/messages', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'sendMessage'])->middleware('throttle:60,1');
        // free in-app video call with the customer (server only relays the call set-up)
        Route::post('service-requests/{id}/calls', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'startCall'])->middleware('throttle:20,1');
        Route::get('service-requests/{id}/calls/{call}', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'showCall']);
        Route::post('service-requests/{id}/calls/{call}/answer', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'answerCall']);
        Route::post('service-requests/{id}/calls/{call}/end', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'endCall']);
        // reference photos / videos on the job
        Route::get('service-requests/{id}/attachments', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'attachments']);
        Route::post('service-requests/{id}/attachments', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'uploadAttachment'])->middleware('throttle:30,1');
        Route::delete('service-requests/{id}/attachments/{attachment}', [\App\Http\Controllers\Api\Admin\ServiceRequestAdminController::class, 'deleteAttachment']);

        // The signed-in user's own figures (every role)
        Route::get('my-stats', [\App\Http\Controllers\Api\Admin\DashboardController::class, 'mine']);

        // Everything below depends on the permissions of the user's app role (see App\Models\AppRole)
        Route::get('dashboard', [\App\Http\Controllers\Api\Admin\DashboardController::class, 'index'])->middleware('mobile.admin:dashboard.view');
        Route::get('reports', [\App\Http\Controllers\Api\Admin\ReportAdminController::class, 'index'])->middleware('mobile.admin:dashboard.view');

        Route::middleware('mobile.admin:orders.view,orders.manage')->group(function () {
            Route::get('orders', [\App\Http\Controllers\Api\Admin\OrderAdminController::class, 'index']);
            Route::get('orders/{id}', [\App\Http\Controllers\Api\Admin\OrderAdminController::class, 'show']);
        });
        Route::post('orders/{id}/status', [\App\Http\Controllers\Api\Admin\OrderAdminController::class, 'updateStatus'])->middleware('mobile.admin:orders.manage');

        Route::middleware('mobile.admin:bookings.view,bookings.manage')->group(function () {
            Route::get('bookings', [\App\Http\Controllers\Api\Admin\BookingAdminController::class, 'index']);
            Route::get('bookings/{id}', [\App\Http\Controllers\Api\Admin\BookingAdminController::class, 'show']);
        });
        Route::middleware('mobile.admin:bookings.manage')->group(function () {
            Route::post('bookings/{id}/status', [\App\Http\Controllers\Api\Admin\BookingAdminController::class, 'updateStatus']);
            Route::post('bookings/{id}/price', [\App\Http\Controllers\Api\Admin\BookingAdminController::class, 'updatePrice']);
        });

        Route::middleware('mobile.admin:maintenance.view,maintenance.manage')->group(function () {
            Route::get('car-maintenance/cars', [\App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class, 'cars']);
            Route::get('car-maintenance/{id}/attachments', [\App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class, 'attachments']);
            Route::apiResource('car-maintenance', \App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class)
                ->only(['index', 'show'])
                ->parameters(['car-maintenance' => 'id'])
                ->names('api.admin.car-maintenance'); // avoid clashing with the web car-maintenance.* route names
        });
        Route::middleware('mobile.admin:maintenance.manage')->group(function () {
            Route::post('car-maintenance/{id}/attachments', [\App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class, 'uploadAttachment'])->middleware('throttle:30,1');
            Route::delete('car-maintenance/{id}/attachments/{attachment}', [\App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class, 'deleteAttachment']);
            Route::post('car-maintenance/{id}/thank-you', [\App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class, 'thankYou'])->middleware('throttle:20,1');
            Route::apiResource('car-maintenance', \App\Http\Controllers\Api\Admin\CarMaintenanceAdminController::class)
                ->only(['store', 'update', 'destroy'])
                ->parameters(['car-maintenance' => 'id'])
                ->names('api.admin.car-maintenance');
        });

        // Point of sale: sell from a chosen branch, receipt on the phone
        Route::middleware('mobile.admin:pos.sell')->prefix('pos')->group(function () {
            Route::get('locations', [\App\Http\Controllers\Api\Admin\PosAdminController::class, 'locations']);
            Route::get('products', [\App\Http\Controllers\Api\Admin\PosAdminController::class, 'products']);
            Route::get('customers', [\App\Http\Controllers\Api\Admin\PosAdminController::class, 'customers']);
            Route::get('sales', [\App\Http\Controllers\Api\Admin\PosAdminController::class, 'index']);
            Route::get('sales/{id}', [\App\Http\Controllers\Api\Admin\PosAdminController::class, 'show']);
            Route::post('sales', [\App\Http\Controllers\Api\Admin\PosAdminController::class, 'store'])->middleware('throttle:60,1');
        });

        Route::middleware('mobile.admin:billboard.manage')->group(function () {
            Route::get('billboard', [\App\Http\Controllers\Api\Admin\BillboardAdminController::class, 'index']);
            Route::post('billboard', [\App\Http\Controllers\Api\Admin\BillboardAdminController::class, 'store']);
            Route::post('billboard/reorder', [\App\Http\Controllers\Api\Admin\BillboardAdminController::class, 'reorder']);
            Route::post('billboard/{id}', [\App\Http\Controllers\Api\Admin\BillboardAdminController::class, 'update']); // POST: multipart uploads
            Route::delete('billboard/{id}', [\App\Http\Controllers\Api\Admin\BillboardAdminController::class, 'destroy']);
        });
    });
});

/*
|--------------------------------------------------------------------------
| Customer roadside / on-demand service requests (Uber-style)
|--------------------------------------------------------------------------
*/
Route::get('service-requests/types', [\App\Http\Controllers\Api\ServiceRequestController::class, 'types']);
Route::middleware('auth:api')->group(function () {
    Route::get('service-requests/active', [\App\Http\Controllers\Api\ServiceRequestController::class, 'active']);
    Route::get('service-requests', [\App\Http\Controllers\Api\ServiceRequestController::class, 'index']);
    Route::post('service-requests', [\App\Http\Controllers\Api\ServiceRequestController::class, 'store'])->middleware('throttle:10,1');
    Route::get('service-requests/{id}', [\App\Http\Controllers\Api\ServiceRequestController::class, 'show']);
    Route::post('service-requests/{id}/cancel', [\App\Http\Controllers\Api\ServiceRequestController::class, 'cancel']);
    Route::get('service-requests/{id}/messages', [\App\Http\Controllers\Api\ServiceRequestController::class, 'messages']);
    Route::post('service-requests/{id}/messages', [\App\Http\Controllers\Api\ServiceRequestController::class, 'sendMessage'])->middleware('throttle:60,1');
    Route::post('service-requests/{id}/calls', [\App\Http\Controllers\Api\ServiceRequestController::class, 'startCall'])->middleware('throttle:20,1');
    Route::get('service-requests/{id}/calls/{call}', [\App\Http\Controllers\Api\ServiceRequestController::class, 'showCall']);
    Route::post('service-requests/{id}/calls/{call}/answer', [\App\Http\Controllers\Api\ServiceRequestController::class, 'answerCall']);
    Route::post('service-requests/{id}/calls/{call}/end', [\App\Http\Controllers\Api\ServiceRequestController::class, 'endCall']);
    Route::get('service-requests/{id}/attachments', [\App\Http\Controllers\Api\ServiceRequestController::class, 'attachments']);
    Route::post('service-requests/{id}/attachments', [\App\Http\Controllers\Api\ServiceRequestController::class, 'uploadAttachment'])->middleware('throttle:30,1');
    Route::delete('service-requests/{id}/attachments/{attachment}', [\App\Http\Controllers\Api\ServiceRequestController::class, 'deleteAttachment']);
});

/** Device push token refresh (customers and admins; whichever user the token belongs to) */
Route::post('device-token', [\App\Http\Controllers\PassportAuthController::class, 'updateDeviceToken'])->middleware(['auth:api', 'throttle:30,1']);
