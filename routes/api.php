<?php
require __DIR__.'/desktop_workspace_api.php';
\Illuminate\Support\Facades\Route::get('desktop-dashboard/update',[\App\Http\Controllers\Dashboard\DesktopDashboardUpdateController::class,'status'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::get('desktop-dashboard/update/installer/{sha}',[\App\Http\Controllers\Dashboard\DesktopDashboardUpdateController::class,'installer'])->where('sha','[a-f0-9]{64}')->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::post('desktop-dashboard/print-outcomes',[\App\Http\Controllers\Api\DesktopDashboardController::class,'printOutcome'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::get('desktop-dashboard/bootstrap',[\App\Http\Controllers\Api\DesktopDashboardController::class,'bootstrap'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::post('desktop-dashboard/delta',[\App\Http\Controllers\Api\DesktopDashboardController::class,'delta'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::post('desktop-dashboard/commands',[\App\Http\Controllers\Api\DesktopDashboardController::class,'ingest'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::post('desktop-dashboard/remote-attempts',[\App\Http\Controllers\Api\DesktopDashboardController::class,'remoteAttempt'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-pos');
\Illuminate\Support\Facades\Route::get('desktop-dashboard/media',[\App\Http\Controllers\Api\DesktopDashboardController::class,'media'])->withoutMiddleware('throttle:api')->middleware('throttle:desktop-dashboard-media');
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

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
// your api is integerated but if you want reintegrate no problem
// to configure jwt-auth visit this link https://jwt-auth.readthedocs.io/en/docs/
use App\Http\Controllers\Payment\PaymobController;

use App\Http\Controllers\Api\V1\Auth\UserController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\SocialAuthController;
use App\Http\Controllers\Api\V1\Auth\VendorController;
use App\Http\Controllers\Api\V1\Auth\DelegateController;
use App\Http\Controllers\Api\V1\Auth\AddressController;
use App\Http\Controllers\Api\V1\User\ConversationController;
use App\Http\Controllers\Api\V1\Home\MainController;
use App\Http\Controllers\Api\V1\Home\CategoryController;
use App\Http\Controllers\Api\V1\Delegate\DelegateOrderController;
use App\Http\Controllers\Api\V1\Vendor\ResturantProductController;
use App\Http\Controllers\Api\V1\Vendor\ResturantController;
use App\Http\Controllers\Api\V1\Vendor\OrderController;
use App\Http\Controllers\Api\V1\Home\CouponWheelController;
use App\Http\Controllers\Api\V1\User\CartController;
use App\Http\Controllers\Api\V1\User\WalletController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\V1\ShippingController;
use App\Http\Controllers\Api\V1\PartnerApplicationController;
use App\Http\Controllers\Api\V1\PartnerServiceRequestController;
use App\Http\Controllers\Api\V1\PartnerEmailAuthController;

Route::prefix('desktop-pos')->withoutMiddleware('throttle:api')->group(function () {
    Route::post('pair',[\App\Http\Controllers\Api\DesktopPosController::class,'pair'])->middleware('throttle:10,1');
    Route::get('snapshot',[\App\Http\Controllers\Api\DesktopPosController::class,'snapshot'])->middleware('throttle:desktop-pos');
    Route::get('health',[\App\Http\Controllers\Api\DesktopPosController::class,'health'])->middleware('throttle:desktop-pos');
    Route::post('sync',[\App\Http\Controllers\Api\DesktopPosController::class,'sync'])->middleware('throttle:desktop-pos');
});

    Route::get('/pament/callback', [PaymobController::class, 'callback']);
    Route::post('/order-payments/paymob/notify', [\App\Http\Controllers\Payment\RestaurantPaymentController::class, 'notify'])->withoutMiddleware('throttle:api')->middleware('throttle:300,1')->name('order-payments.notify');
    Route::get('/order-payments/paymob/return', [\App\Http\Controllers\Payment\RestaurantPaymentController::class, 'returnFromGateway'])->name('order-payments.return');

    // Wallet callbacks verify payment through authenticated gateway inquiry.
    Route::post('/wallet-topup/paymob/notify', [\App\Http\Controllers\Payment\WalletTopupController::class, 'notify'])->withoutMiddleware('throttle:api')->middleware('throttle:300,1')->name('wallet-topups.notify');
    Route::get('/wallet-topup/paymob/return', [\App\Http\Controllers\Payment\WalletTopupController::class, 'returnFromGateway'])->name('wallet-topups.return');



// Social Auth Routes
Route::group(['prefix' => 'auth/social', 'namespace' => 'Api\V1\Auth'], function () {
    Route::post('{provider}/token', [SocialAuthController::class, 'handleProviderToken']);
    Route::get('{provider}/redirect', [SocialAuthController::class, 'redirectToProvider']);
    Route::get('{provider}/callback', [SocialAuthController::class, 'handleProviderCallback']);
    Route::get('back' , [SocialAuthController::class, 'back'])->name('auth.back');
});

Route::group(['namespace'  => 'Api',  'middleware' => ['CheckLang']], function () {

    Route::get('/about-main', [MainController::class, 'getAboutMain']);
    Route::post('/store-contact', [MainController::class, 'storeContact']);
    Route::get('/setting', [MainController::class, 'getSetting']);
    Route::get('/splashes', [MainController::class, 'splashes']);
    Route::get('/areas', [MainController::class, 'areas']);
    Route::get('/help', [MainController::class, 'help']);
    Route::get('/slidears', [MainController::class, 'slidears']);
    Route::get('/advertising', [MainController::class, 'advertising']);
    Route::get('/coupon_wheels', [CouponWheelController::class, 'coupon_wheels']);
    // The customer app's forced update: the lowest version allowed per platform and its store link.
    Route::get('/app-version', [\App\Http\Controllers\Api\V1\Home\AppVersionController::class, 'show'])->middleware('throttle:60,1');
    // Address search of the customer app, through the server's key.
    Route::get('/places/search', [\App\Http\Controllers\Api\V1\Home\PlaceSearchController::class, 'index'])->middleware('throttle:20,1');
    Route::get('/daily-advertising', [MainController::class, 'dailyAdvertising']);

    Route::get('/go-stores/order-capabilities', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'capabilities']);
    Route::post('/go-stores/paymob/webhook', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'webhook'])->withoutMiddleware('throttle:api')->middleware('throttle:300,1')->name('go-stores.paymob-webhook');
    Route::get('/go-stores/payment-return', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'paymentReturn'])->name('go-stores.payment-return');

    Route::get('/go-stores/browse', [\App\Http\Controllers\Api\V1\GoStores\BrowseController::class, 'index']);
    Route::get('/go-stores/browse/{store}', [\App\Http\Controllers\Api\V1\GoStores\BrowseController::class, 'show'])->whereNumber('store');

    // GO Partners public onboarding and discovery
    Route::post('/partner-auth/email/request', [PartnerEmailAuthController::class, 'requestCode'])->middleware('throttle:10,1');
    Route::post('/partner-auth/email/verify', [PartnerEmailAuthController::class, 'verifyCode'])->middleware('throttle:20,1');
    Route::post('/partner-auth/password/reset', [PartnerEmailAuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::get('/professions', [PartnerApplicationController::class, 'indexProfessions']);
    Route::post('/partner-applications', [PartnerApplicationController::class, 'store']);
    Route::post('/partner-applications/catalog-upload', [PartnerApplicationController::class, 'startCatalogUpload'])->middleware('throttle:5,1');
    Route::post('/partner-applications/catalog-images', [PartnerApplicationController::class, 'uploadCatalogImages']);
    Route::post('/partner-applications/status', [PartnerApplicationController::class, 'status']);
    Route::post('/partner-applications/activate', [PartnerApplicationController::class, 'activate']);
    Route::get('/professions/{professionKey}/partners', [PartnerApplicationController::class, 'partners']);

    Route::get('/categorys', [CategoryController::class,'getCategorys']);    
    Route::get('/products', [CategoryController::class,'getProducts']);    
    Route::get('/products/{product}', [CategoryController::class,'getSingleProduct']);    

    Route::get('/resturants', [CategoryController::class,'getResturants']);    
    Route::get('/featured_resturants', [CategoryController::class,'getFeaturedResturants']);    
    Route::get('/resturants/{resturant}', [CategoryController::class,'getResturant']);    
    Route::post('/resturants/{resturant}/wishlist', [CategoryController::class,'wishlistResturant']);    
    Route::get('/resturants/last/search', [CategoryController::class,'getLastSearch']);    
    Route::delete('/resturants/last-search/{id}/delete',[CategoryController::class,'deleteSearch']);
    Route::get('/resturants/{resturant}/products', [CategoryController::class,'getResturantProduct']);  
    Route::get('resturants/item/{menue}', [CategoryController::class,'getProduct']);


    // Insert your Api Here Start //
        Route::group(['middleware' => 'guest'], function () {
        Route::group(['prefix' => 'user'],function(){

            Route::post('/register', [UserController::class, 'register']);
            Route::post('/login', [UserController::class, 'login']);
            Route::post('/code_activate', [UserController::class, 'check_code_activate']);
            Route::post('/resend_code', [UserController::class, 'resend_code']);
            Route::post('/access_sms', [UserController::class, 'access_sms']);
            
            Route::post('/check_mobile_has_account', [UserController::class, 'check_mobile_has_account']);

            Route::post('/forget_pass', [UserController::class, 'forget_pass']);
            Route::post('/check_code', [UserController::class, 'check_code_forget_pass']);
            Route::post('/reset_password', [UserController::class, 'reset_password']);
        });
        // ===================================delegate and vendor=================================
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/signup', [AuthController::class, 'register']);
        Route::get('contract/{account_type}',[AuthController::class,'contract']);

       
    });

    Route::group(['middleware' => ['auth:api','app.scope','custom.jwt']], function () {
        Route::post('go-stores/quote', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'quote'])->middleware('throttle:20,1');
        Route::get('go-stores/orders', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'index']);
        Route::post('go-stores/orders', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'store'])->middleware('throttle:20,1');
        Route::get('go-stores/orders/{order}', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'show'])->whereNumber('order');
        Route::post('go-stores/orders/{order}/action', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'action'])->whereNumber('order')->middleware('throttle:20,1');
        Route::post('go-stores/orders/{order}/checkout', [\App\Http\Controllers\Api\V1\GoStores\OrderController::class, 'checkout'])->whereNumber('order')->middleware('throttle:20,1');

        Route::get('go-stores/catalog', [\App\Http\Controllers\Api\V1\GoStores\CatalogController::class, 'index']);
        Route::post('go-stores/profile', [\App\Http\Controllers\Api\V1\GoStores\CatalogController::class, 'store']);
        Route::post('go-stores/products', [\App\Http\Controllers\Api\V1\GoStores\CatalogController::class, 'save']);
        Route::post('go-stores/products/{product}', [\App\Http\Controllers\Api\V1\GoStores\CatalogController::class, 'save'])->whereNumber('product');

    
Route::post('/pusher/auth', function (Request $request) {
    if (Auth::check()) {
        // The keys come from the configuration: once it is cached, env() here returns nothing.
        $settings = config('broadcasting.connections.pusher');
        if (empty($settings['key']) || empty($settings['secret']) || empty($settings['app_id'])) {
            return response()->json(['error' => 'Realtime is not configured'], 503);
        }
        $pusher = new Pusher\Pusher((string) $settings['key'], (string) $settings['secret'], (string) $settings['app_id'],
            array_filter(['cluster' => $settings['options']['cluster'] ?? null]));

        $socketId = $request->input('socket_id');
        $channelName = $request->input('channel_name');
        // Pusher refuses (with an exception) a connection number that is not its own: answered as a bad request.
        if (! is_string($socketId) || ! preg_match('/\A\d+\.\d+\z/', $socketId)) {
            return response()->json(['error' => 'Invalid socket id'], 422);
        }
        if ($channelName === 'private-user.' . Auth::id()) {
            $auth = $pusher->socket_auth($channelName, $socketId);
            $response = json_decode($auth, true);
            return response()->json([
                'auth' => $response['auth'],
                'channel_data' => [
                    'user_id' => (int) Auth::id()
                ]
            ]);
        }


        return response()->json(['error' => 'Unauthorized'], 403);
    }

    return response()->json(['error' => 'Unauthenticated'], 401);
});    
            Route::get('/getCitiesInCountry', [MainController::class, 'getCitiesInCountry']);
            Route::post('can_deliver',[CartController::class,'canDeliver']);

        Route::get('/notifications', [UserController::class, 'get_notifications']);
                Route::post('send-notification',[NotificationController::class,'send']);
        
        Route::group(['prefix' => 'delegate'],function(){
            Route::post('/connected/update', [UserController::class,'updateConnected']);
            Route::get('/service-requests', [PartnerServiceRequestController::class, 'partnerIndex']);
            Route::post('/service-requests/{serviceRequest}/status', [PartnerServiceRequestController::class, 'updateStatus']);
            Route::get('/orders', [DelegateOrderController::class,'getOrders']);
            Route::get('/orders/{order}', [DelegateOrderController::class,'getSingleOrder']);
            Route::post('accept_decline/orders/{order}', [DelegateOrderController::class,'acceptDeclineOrder']);
            Route::post('shipping/orders/{order}/offer', [DelegateOrderController::class,'submitShippingOffer']);
            Route::post('shipping/orders/{order}/offer/revise', [DelegateOrderController::class,'reviseShippingOffer']);
            Route::post('shipping/orders/{order}/offer/respond', [DelegateOrderController::class,'respondShippingRevision']);
            Route::post('orders/{order}/completed', [DelegateOrderController::class,'orderCompleted']);
            Route::get('/reports', [DelegateOrderController::class, 'reports']);
            // The phone that receives this partner's order and chat notices.
            Route::post('device', [\App\Http\Controllers\Api\V1\Delegate\DeviceController::class, '__invoke'])->middleware('throttle:20,1');
            // A chat message's push, sent by the server (the courier app holds no Firebase key).
            Route::post('chat_notify', [\App\Http\Controllers\Api\V1\Delegate\ChatPushController::class, '__invoke'])->middleware('throttle:30,1');
            Route::post('transfer/order/{order}/price',[DelegateOrderController::class,'transfer_order_price']);
        });
    
        Route::group(['prefix' => 'vendor'],function(){

            Route::get('/items', [ResturantProductController::class,'index']);
            Route::post('/items', [ResturantProductController::class,'store']);
            Route::post('/items/{menu}', [ResturantProductController::class,'update']);
            Route::delete('/items/{menu}', [ResturantProductController::class,'destroy']);
            Route::post('/copy/items', [ResturantProductController::class,'copy_menu']);
            Route::get('menu/item/{menu}', [ResturantProductController::class,'show']);
            Route::put('update/menu/item/{menu}/status', [ResturantProductController::class,'update_item_status']);

            Route::post('/resturants/{resturant}', [ResturantController::class,'updateStatus']);
            Route::post('/resturants/{resturant}/update', [ResturantController::class,'updateResturant']);
            Route::post('update/{resturant}/resturant-location',[ResturantController::class,'updateResturantLocation']);

            Route::get('/orders', [OrderController::class,'getOrders']);
            Route::get('/orders/{order}', [OrderController::class,'getSingleOrder']);
            Route::post('/orders/{order}/update', [OrderController::class,'updateOrder']);
            
            Route::get('/search-delegate', [OrderController::class,'searchDelegates']);
            Route::post('update/orders/{order}/status', [OrderController::class,'updateOrderStatus']);
            Route::post('/orders/{order}/accept', [OrderController::class,'acceptOrder']);

            Route::get('/reports', [OrderController::class, 'reports']);
            Route::post('update/orders/{order}/total/price', [OrderController::class,'updateOrderTotalPrice']);
            
            Route::post('transfer/order/{order}/price',[OrderController::class,'transfer_order_price']);


        });
        Route::group(['prefix' => 'user'],function(){
            Route::post('/check-otp-order', [UserController::class, 'checkOtpFirstOrder']);
            Route::get('/partner-service-requests', [PartnerServiceRequestController::class, 'customerIndex']);
            Route::post('/partner-service-requests', [PartnerServiceRequestController::class, 'store']);

            Route::get('/profile', [UserController::class,'userProfile'])->withoutMiddleware('custom.jwt');
            Route::get('/notifications', [UserController::class,'get_notifications']);
            Route::delete('/notifications/{id}', [UserController::class,'deleteNotifications']);

            Route::post('/update-profile', [UserController::class,'userUpdateProfile']);    
            Route::put('/update-profile-avatar', [UserController::class,'userUpdateProfilePhoto']);    
            
            Route::post('update/{user}/user-location',[UserController::class,'updateUserLocation']);

            Route::get('/wishlist', [UserController::class,'userWishlist']);
            
            Route::post('deactivate_account', [UserController::class, 'deactivate_account']);
            Route::post('delete_account', [UserController::class, 'delete_account']);

            Route::get('/conversations', [ConversationController::class,'conversations']);
            Route::get('/conversation/{id}', [ConversationController::class,'conversation']);
            Route::post('send_message', [ConversationController::class,'send_message']);
            Route::get('new_conversation/{id}',[ConversationController::class,'new_conv']);
            // A chat message's push, sent by the server (the app holds no Firebase key).
            Route::post('chat_notify', [\App\Http\Controllers\Api\V1\User\ChatPushController::class, '__invoke'])->middleware('throttle:30,1');
            
            
            Route::get('address',[AddressController::class,'index']);
            Route::get('address/{id}',[AddressController::class,'show']);
            Route::post('store/address',[AddressController::class,'store']);
            Route::post('update/address/{id}',[AddressController::class,'update']);
            Route::delete('delete/address/{id}',[AddressController::class,'destroy']);



            Route::post('/coupon_subscripes', [CouponWheelController::class, 'coupon_subscripes']); 

            Route::post('product_calculate_price',[CartController::class,'product_calculate_price']);
            Route::post('cart/store',[CartController::class,'store']);
            Route::post('cart/{id}/update/item',[CartController::class,'update_cart_item']);
            Route::get('cart/{id}/show',[CartController::class,'show']);
            Route::post('reorder',[CartController::class,'reorder']);
            Route::post('cart/{id}/update',[CartController::class,'update']);
            Route::get('cart/index',[CartController::class,'index']);
            Route::get('cart/count',[CartController::class,'cart_count']);
            Route::post('order/payment',[CartController::class,'order_payment']);
            Route::get('order/{id}',[CartController::class,'order']);
            Route::get('orders',[CartController::class,'orders']);
            Route::post('cart/remove',[CartController::class,'removeCart']);
            Route::post('cancel/order/{id}',[CartController::class,'cancel_order']);
            Route::get('previous/order/resturant',[CartController::class,'previous_order']);
            Route::get('previous/order/resturant/{id}',[CartController::class,'previous_order_products']);
            Route::post('review/order',[CartController::class,'review_order']);
            Route::post('commission/order/delegate',[CartController::class,'commission_order_delegate']);
            
            Route::post('charging/wallet',[WalletController::class,'charging_wallet'])->withoutMiddleware('custom.jwt');
            Route::get('get/charging/wallet',[WalletController::class,'get_wallet'])->withoutMiddleware('custom.jwt');
            Route::get('last/order',[CartController::class,'last_order']);
        });
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::post('update-profile/{account_type}',[AuthController::class,'UpdateProfile']);
        Route::post('update-photo/{account_type}',[AuthController::class,'UpdatePhoto']);
        
        Route::post('logout/{account_type?}',[AuthController::class,'logout']);
        Route::get('profile',[AuthController::class,'profile'])->withoutMiddleware('custom.jwt');
        Route::post('update/position',[AuthController::class,'UpdatePosition']);
        Route::post('update/phone',[AuthController::class,'UpdatePhone']);
        // transfer wallet
        Route::post('check/user/transfer',[WalletController::class,'check_user']);
        Route::post('transfer/wallet',[WalletController::class,'transfer_wallet']);
        
        // =====================shipping orders========================
       Route::group(['prefix' => 'shipping'],function(){
           Route::post('new/order',[ShippingController::class,'store']);
           Route::post('order/payment',[ShippingController::class,'order_payment']);
           Route::post('order/update/actual/price',[ShippingController::class,'updated_actual_price']);
           Route::get('search/delegates',[ShippingController::class,'search_deleagates']);
           Route::get('get/orders',[ShippingController::class,'get_orders']);
           Route::get('orders/{id}',[ShippingController::class,'single_order']);
           Route::get('{id}/accepted/delegates',[ShippingController::class,'accepted_delegates']);
           Route::post('accept/delegate',[ShippingController::class,'accept_delegate']);
           
       });
       
    });
    // Insert your Api Here End //
});

// WhatsApp webhook integration
require __DIR__.'/whatsapp.php';

require __DIR__.'/meta_messaging.php';

require __DIR__.'/customer_crm_api.php';

// A client's own copy takes its yearly subscription from the main GO ERP dashboard (signed).
\Illuminate\Support\Facades\Route::post('erp-client/state', \App\Http\Controllers\Clients\ClientStateController::class)
    ->withoutMiddleware([\App\Http\Middleware\EnsureGoSchema::class, 'throttle:api'])->middleware('throttle:30,1')->name('erp-client.state');


// Dedicated registration for the typed ActivityKit content-state client.
\Illuminate\Support\Facades\Route::middleware(['CheckLang', 'auth:api', 'app.scope', 'custom.jwt', 'throttle:60,1'])->group(function () {
    \Illuminate\Support\Facades\Route::post('user/order-activity-subscriptions', [\App\Http\Controllers\Api\V1\User\OrderActivitySubscriptionController::class, 'store']);
    \Illuminate\Support\Facades\Route::post('user/order-activity-subscriptions/unregister', [\App\Http\Controllers\Api\V1\User\OrderActivitySubscriptionController::class, 'unregister']);
});
