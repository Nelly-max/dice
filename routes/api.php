<?php

use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\V1;
use App\Http\Middleware\MobileAuth;
use App\Http\Middleware\MobileSession;
use Illuminate\Support\Facades\Route;

Route::get('/properties', [PropertyController::class, 'index']);
Route::get('/properties/{id}', [PropertyController::class, 'show']);

/*
|--------------------------------------------------------------------------
| Smart Market mobile app: /api/v1
|--------------------------------------------------------------------------
| Every request carries X-Device-Id (MobileSession) and, when signed in,
| "Authorization: Bearer <token>" (Laravel Sanctum). The app's delivery location
| travels as X-Latitude / X-Longitude. Answers are JSON: {"data": ...} or
| {"message": "...", "code": "..."}. See app/Http/Controllers/Api/V1.
|
| Rate limits (AppServiceProvider): mobile (per person / phone), mobile-auth (sign-in).
| Never change what an existing v1 endpoint returns in a way that breaks older app
| versions still on people's phones: add fields, or add /api/v2.
*/

Route::get('/v1/health', [V1\MetaController::class, 'health'])->name('api.v1.health');

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware([MobileSession::class, 'throttle:mobile'])
    ->group(function () {

        Route::get('/meta', [V1\MetaController::class, 'meta'])->name('meta');
        Route::get('/location', [V1\MetaController::class, 'location'])->name('location');

        // the website's Settings page and its information pages (About, Help, Contact, Terms, Privacy)
        Route::get('/settings', [V1\PagesController::class, 'settings'])->name('settings');
        Route::get('/pages/{slug}', [V1\PagesController::class, 'show'])->where('slug', '[a-z-]+')->name('pages.show');

        // delivery-location sheet: address search like the website's map (Google, key kept on the server)
        Route::middleware('throttle:60,1')->group(function () {
            Route::get('/places/autocomplete', [V1\PlacesController::class, 'autocomplete'])->name('places.autocomplete');
            Route::get('/places/reverse', [V1\PlacesController::class, 'reverse'])->name('places.reverse');
            Route::get('/places/{placeId}', [V1\PlacesController::class, 'place'])->where('placeId', '[A-Za-z0-9_-]+')->name('places.show');
        });

        // sign-in (extra limit against password guessing)
        Route::middleware('throttle:mobile-auth')->prefix('auth')->group(function () {
            Route::post('/login', [V1\AuthController::class, 'login'])->name('auth.login');
            Route::post('/register', [V1\AuthController::class, 'register'])->name('auth.register');
            Route::post('/password/forgot', [V1\AuthController::class, 'forgot'])->name('auth.forgot');
            Route::post('/password/verify', [V1\AuthController::class, 'verifyCode'])->name('auth.verify');
            Route::post('/password/reset', [V1\AuthController::class, 'reset'])->name('auth.reset');
        });

        // browsing: signed in or not
        Route::get('/search', V1\SearchController::class)->name('search');

        Route::get('/gas', [V1\GasController::class, 'index'])->name('gas');
        Route::get('/gas/{id}', [V1\GasController::class, 'show'])->whereNumber('id')->name('gas.show');

        Route::get('/water', [V1\WaterController::class, 'index'])->name('water');
        Route::get('/water/{id}', [V1\WaterController::class, 'show'])->whereNumber('id')->name('water.show');

        Route::get('/home-city', [V1\HomeCityController::class, 'index'])->name('homecity');
        Route::get('/home-city/property/{id}', [V1\HomeCityController::class, 'show'])->whereNumber('id')->name('homecity.show');
        Route::get('/airbnb', [V1\AirbnbController::class, 'index'])->name('airbnb');
        Route::get('/airbnb/stay/{id}', [V1\AirbnbController::class, 'show'])->where('id', '[0-9A-Za-z-]+')->name('airbnb.show');
        Route::get('/pros', [V1\ProsController::class, 'index'])->name('pros');
        Route::get('/pros/{account}', [V1\ProsController::class, 'show'])->where('account', 'PRO[0-9]+')->name('pros.show');

        Route::prefix('shops/{shop}')
            ->where(['shop' => 'homemarket|liquorhub|glamroom|farmmarket'])
            ->group(function () {
                Route::get('/', [V1\ShopController::class, 'home'])->name('shop');
                Route::get('/products', [V1\ShopController::class, 'products'])->name('shop.products');
                Route::get('/products/{id}', [V1\ShopController::class, 'show'])->whereNumber('id')->name('shop.product');
                Route::get('/stores', [V1\ShopController::class, 'stores'])->name('shop.stores');
                Route::get('/categories/{id}', [V1\ShopController::class, 'category'])->whereNumber('id')->name('shop.category');
            });

        // the cart, like the website's: open to guests (kept on this phone's session), moved onto
        // the account when they sign in (AuthController); signing in is needed only at checkout
        Route::get('/cart', [V1\CartController::class, 'index'])->name('cart');
        Route::get('/cart/count', [V1\CartController::class, 'count'])->name('cart.count');
        Route::post('/cart/items', [V1\CartController::class, 'add'])->name('cart.add');
        Route::patch('/cart/items/{id}', [V1\CartController::class, 'update'])->whereNumber('id')->name('cart.update');
        Route::delete('/cart/items/{id}', [V1\CartController::class, 'remove'])->whereNumber('id')->name('cart.remove');
        Route::post('/cart/shop/clear', [V1\CartController::class, 'clearShop'])->name('cart.shop.clear');

        // signed in
        Route::middleware(MobileAuth::class)->group(function () {
            Route::get('/auth/me', [V1\AuthController::class, 'me'])->name('auth.me');
            Route::post('/auth/refresh', [V1\AuthController::class, 'refresh'])->name('auth.refresh');
            Route::post('/auth/logout', [V1\AuthController::class, 'logout'])->name('auth.logout');
            Route::post('/auth/logout-all', [V1\AuthController::class, 'logoutAll'])->name('auth.logout-all');

            Route::put('/account', [V1\AuthController::class, 'updateProfile'])->name('account.update');
            Route::post('/account/photo', [V1\AuthController::class, 'updatePhoto'])->name('account.photo');
            Route::put('/account/password', [V1\AuthController::class, 'changePassword'])->name('account.password');
            Route::delete('/account', [V1\AuthController::class, 'destroy'])->middleware('throttle:mobile-auth')->name('account.delete');

            Route::post('/checkout/quote', [V1\CheckoutController::class, 'quote'])->name('checkout.quote');
            Route::post('/checkout/invoice', [V1\CheckoutController::class, 'invoice'])->name('checkout.invoice');

            Route::get('/payments/{invoice}', [V1\PaymentController::class, 'show'])->name('payments.show');
            Route::post('/payments/{invoice}/mpesa', [V1\PaymentController::class, 'mpesa'])->name('payments.mpesa');
            Route::get('/payments/{invoice}/status', [V1\PaymentController::class, 'status'])->name('payments.status');

            Route::get('/orders', [V1\OrderController::class, 'index'])->name('orders');
            Route::get('/orders/{uuid}', [V1\OrderController::class, 'show'])->name('orders.show');

            Route::post('/home-city/property/{id}/viewing', [V1\HomeCityController::class, 'viewing'])->whereNumber('id')->middleware('throttle:10,1')->name('homecity.viewing');
            Route::post('/airbnb/stay/{id}/book', [V1\AirbnbController::class, 'book'])->where('id', '[0-9A-Za-z-]+')->middleware('throttle:10,1')->name('airbnb.book');
            Route::post('/pros/{account}/book', [V1\ProsController::class, 'book'])->where('account', 'PRO[0-9]+')->middleware('throttle:6,1')->name('pros.book');
            Route::get('/bookings', [V1\BookingsController::class, 'index'])->name('bookings');
            Route::get('/bookings/{reference}', [V1\BookingsController::class, 'show'])->where('reference', 'BK-[A-Za-z0-9]{6}')->name('bookings.show');
            Route::post('/bookings/{reference}/cancel', [V1\BookingsController::class, 'cancel'])->where('reference', 'BK-[A-Za-z0-9]{6}')->name('bookings.cancel');

            // the Hub's team pages (V1\TeamController: marketer, referrals, leads; V1\CrewController:
            // rider account and application, professional profile and jobs, finance)
            Route::get('/team/marketer', [V1\TeamController::class, 'marketer'])->name('team.marketer');
            Route::post('/team/marketer', [V1\TeamController::class, 'join'])->name('team.marketer.join');
            Route::put('/team/marketer', [V1\TeamController::class, 'update'])->name('team.marketer.update');
            Route::get('/team/referrals', [V1\TeamController::class, 'referrals'])->name('team.referrals');
            Route::get('/team/referrals/{id}', [V1\TeamController::class, 'referral'])->whereNumber('id')->name('team.referral');
            Route::get('/team/leads', [V1\TeamController::class, 'leads'])->name('team.leads');
            Route::get('/team/leads/options', [V1\TeamController::class, 'leadOptions'])->name('team.leads.options');
            Route::post('/team/leads', [V1\TeamController::class, 'storeLead'])->middleware('throttle:20,1')->name('team.leads.store');
            Route::get('/team/leads/{id}', [V1\TeamController::class, 'lead'])->whereNumber('id')->name('team.lead');
            Route::get('/team/places/towns/{county}', [V1\TeamController::class, 'towns'])->whereNumber('county')->name('team.towns');
            Route::get('/team/places/areas/{town}', [V1\TeamController::class, 'areas'])->whereNumber('town')->name('team.areas');
            Route::get('/crew/rider', [V1\CrewController::class, 'rider'])->name('crew.rider');
            Route::put('/crew/rider', [V1\CrewController::class, 'updateRider'])->name('crew.rider.update');
            Route::post('/crew/rider/apply', [V1\CrewController::class, 'apply'])->middleware('throttle:6,1')->name('crew.rider.apply');
            Route::post('/crew/rider/application', [V1\CrewController::class, 'updateApplication'])->middleware('throttle:10,1')->name('crew.rider.application');
            Route::get('/crew/professional', [V1\CrewController::class, 'professional'])->name('crew.professional');
            Route::post('/crew/professional', [V1\CrewController::class, 'saveProfessional'])->middleware('throttle:20,1')->name('crew.professional.save');
            Route::get('/crew/jobs', [V1\CrewController::class, 'jobs'])->name('crew.jobs');
            Route::get('/crew/jobs/{id}', [V1\CrewController::class, 'showJob'])->whereNumber('id')->name('crew.job');
            Route::patch('/crew/jobs/{id}', [V1\CrewController::class, 'updateJob'])->whereNumber('id')->name('crew.job.update');
            Route::get('/crew/finance', [V1\CrewController::class, 'finance'])->name('crew.finance');

            // the Hub dashboard and the rider's work (V1\RiderController reuses the website's rider code)
            Route::get('/hub', [V1\RiderController::class, 'hub'])->name('hub');
            Route::post('/rider/status', [V1\RiderController::class, 'status'])->name('rider.status');
            Route::post('/rider/gps', [V1\RiderController::class, 'gps'])->middleware('throttle:30,1')->name('rider.gps');
            Route::post('/rider/location', [V1\RiderController::class, 'location'])->middleware('throttle:30,1')->name('rider.location');
            Route::get('/rider/request', [V1\RiderController::class, 'pending'])->middleware('throttle:40,1')->name('rider.request');
            Route::post('/rider/requests/{id}/accept', [V1\RiderController::class, 'accept'])->whereNumber('id')->name('rider.accept');
            Route::get('/rider/route', [V1\RiderController::class, 'route'])->middleware('throttle:30,1')->name('rider.route');
            Route::get('/rider/deliveries', [V1\RiderController::class, 'deliveries'])->name('rider.deliveries');
            Route::get('/rider/deliveries/{id}', [V1\RiderController::class, 'show'])->whereNumber('id')->name('rider.delivery');
            Route::get('/rider/deliveries/{id}/state', [V1\RiderController::class, 'state'])->whereNumber('id')->name('rider.delivery.state');
            Route::post('/rider/deliveries/{id}/arrived-shop', [V1\RiderController::class, 'arrived'])->whereNumber('id')->name('rider.delivery.arrived');
            Route::post('/rider/deliveries/{id}/pickup', [V1\RiderController::class, 'pickup'])->whereNumber('id')->name('rider.delivery.pickup');
            Route::post('/rider/deliveries/{id}/start', [V1\RiderController::class, 'start'])->whereNumber('id')->name('rider.delivery.start');
            Route::post('/rider/deliveries/{id}/deliver', [V1\RiderController::class, 'deliver'])->whereNumber('id')->name('rider.delivery.deliver');

            Route::get('/notifications', [V1\OrderController::class, 'notifications'])->name('notifications');
            Route::post('/notifications/read', [V1\OrderController::class, 'readNotifications'])->name('notifications.read');
            // this phone's push address (the app's notifications in the phone's notification panel)
            Route::post('/push-token', [V1\PushController::class, 'store'])->name('push.token');
        });
    });
