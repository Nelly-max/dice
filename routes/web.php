<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

use App\Http\Controllers\Auth\AuthController;

use App\Http\Controllers\Web\SubdivisionsController;
use App\Http\Controllers\Web\LocationController;
use App\Http\Controllers\Web\DeliveryLocationController;

use App\Http\Controllers\Web\HomeCity\PropertyController;
use App\Http\Controllers\Web\HomeMarket\ItemsController;
use App\Http\Controllers\Web\LiquorHub\ItemsController as LiquorItemsController;
use App\Http\Controllers\Web\GlamRoom\ItemsController as GlamItemsController;
use App\Http\Controllers\Web\FarmMarket\ItemsController as FarmItemsController;
use App\Http\Controllers\Web\CookingGas\ProductController;

use App\Http\Controllers\Web\Cart\CartController;
use App\Http\Controllers\Web\Cart\CheckoutController;
use App\Http\Controllers\Web\Cart\CheckoutControllerV2;

use App\Http\Controllers\Web\Payment\PaymentController;
use App\Http\Controllers\Web\OrderPayment\MpesaPaymentController;
use App\Http\Controllers\Web\OrderPayment\StatusController;
use App\Http\Controllers\Web\OrderPayment\MpesaC2BPaymentController;
use App\Http\Controllers\Web\Order\OrderController;

use App\Http\Controllers\Web\Hub\ProfileController;
use App\Http\Controllers\Web\Hub\DeliveryController;
use App\Http\Controllers\Web\Hub\MarketerController;
use App\Http\Controllers\Web\Hub\RiderController;
use App\Http\Controllers\Web\Hub\RiderLocationController;

use App\Models\Customer\Cart;

    /*
    |--------------------------------------------------------------------------
    | HOME / ACCOUNT ROUTES
    |--------------------------------------------------------------------------
    */

    // Sitemaps for Google Search Console: submit /sitemap.xml (it lists the others).
    Route::get('/sitemap.xml', [\App\Http\Controllers\Web\SitemapController::class, 'index'])
        ->name('sitemap');
    Route::get('/sitemaps/{name}.xml', [\App\Http\Controllers\Web\SitemapController::class, 'show'])
        ->where('name', '[a-z-]+')->name('sitemap.show');

    Route::get('/', [SubdivisionsController::class, 'index'])
        ->name('home');

    Route::get('/setting', fn () => view('setting'))
        ->name('setting');

    // Every subdivision in one list (the "Products" tab)
    Route::get('/products', [SubdivisionsController::class, 'products'])
        ->name('products');

    // Shareable information pages: /about, /help, /contact, /terms, /privacy-policy
    // (list in config/smartmarket.php). Constrained to those slugs, so it never
    // catches a subdivision weblink.
    Route::get('/{page}', [\App\Http\Controllers\Web\PageController::class, 'show'])
        ->whereIn('page', array_keys(config('smartmarket.pages', [])))
        ->name('page');

    Route::get('/account/login', [AuthController::class, 'showLoginForm'])
        ->name('login');

    Route::get('/account/register', [AuthController::class, 'showRegistrationForm'])
        ->name('account.register');

    Route::post('/account/register', [AuthController::class, 'register'])
        ->name('account.register.create');

    Route::post('/account/login', [AuthController::class, 'login'])
        ->name('account.login');

    Route::post('/account/logout', [AuthController::class, 'logout'])
        ->name('logout');

    Route::get('/account/password-reset', fn () => view('Auth.resetPassword'))
        ->name('account.resetpassword');    

    Route::post('/password/reset/request', [ AuthController::class, 'requestPasswordReset',])
        ->name('password.reset.request');    
        
    Route::get('/password/reset/otp', [AuthController::class, 'showOtp'])
            ->name('otp.page');

    Route::post('/password/reset/verify-otp', [AuthController::class, 'verifyOtp'])
        ->name('otp.verify');

    Route::post('/password/reset/resend-otp', [AuthController::class, 'resendOtp'])
        ->name('otp.resend');

    Route::get('/account/new-pass', fn () => view('Auth.resetPassNew'))
        ->name('account.newpassword');   
    
    Route::post('account/update-password', [AuthController::class, 'updatePassword'])
        ->name('password.reset.update');




    /*
    |--------------------------------------------------------------------------
    | CUSTOMER ACCOUNT ROUTES
    |--------------------------------------------------------------------------
    */

    Route::get('/account-details', [CheckoutController::class, 'accountDetails'])
        ->middleware('auth:customer')
        ->name('account.details');


    /*
    |--------------------------------------------------------------------------
    | MAJOR / SUBDIVISION PRODUCT ROUTES
    |--------------------------------------------------------------------------
    */

    Route::get('/major-division/{id}', [SubdivisionsController::class, 'products'])
        ->name('products.byMajorDivision');

    Route::get('/sub-division/{id}', [ProductController::class, 'bySubDivision'])
        ->name('products.bySubDivision');


    /*
    |--------------------------------------------------------------------------
    | CUSTOMER DELIVERY LOCATION
    |--------------------------------------------------------------------------
    |
    | IMPORTANT:
    | These routes MUST appear before:
    |
    | Route::get('/{weblink}', ...)
    |
    | Otherwise /delivery-location can be captured by the subdivision
    | wildcard route.
    |
    */

    Route::post('/delivery-location', [DeliveryLocationController::class, 'store'])
        ->name('delivery.location.store');

    Route::get('/delivery-location', [DeliveryLocationController::class, 'get'])
        ->name('delivery.location.get');

    Route::delete('/delivery-location', [DeliveryLocationController::class, 'clear'])
        ->name('delivery.location.clear');


    /*
    |--------------------------------------------------------------------------
    | CART ROUTES
    |--------------------------------------------------------------------------
    */

    Route::prefix('cart')->group(function () {

        Route::get('/', [CartController::class, 'view'])
            ->name('cart.index');

        Route::post('/add', [CartController::class, 'addToCart'])
            ->name('cart.add');

        Route::put('/update', [CartController::class, 'update'])
            ->name('cart.update');

        Route::get('/status', [CartController::class, 'status'])
            ->name('cart.status');

        Route::delete('/remove/{id}', [CartController::class, 'remove'])
            ->name('cart.remove');

        Route::get('/clear', [CartController::class, 'clear'])
            ->name('cart.clear');

        // checkout: the delivery location is too far from a shop -> empty that shop's items
        Route::post('/shop/clear', [CartController::class, 'clearShop'])
            ->name('cart.shop.clear');

        Route::get('/count', function () {
            return [
                'count' => Cart::forCurrent()->sum('quantity')
            ];
        });

        Route::get('/checkout', [CheckoutController::class, 'checkout'])
            ->name('cart.checkout');

        Route::post('/checkout/select', [CheckoutController::class, 'selectShipment'])
            ->name('cart.checkout.select');

        Route::get('/checkout/account-details', [CheckoutController::class, 'accountDetails'])
            ->middleware('auth:customer')
            ->name('cart.checkout.account.details');

        Route::post('/checkout/distance', [CheckoutController::class, 'calculateDistance']);

        Route::post('/checkout/prepare', [CheckoutController::class, 'prepare'])
            ->name('checkout.prepare');
    });


    /*
    |--------------------------------------------------------------------------
    | INVOICE ROUTES
    |--------------------------------------------------------------------------
    */

    Route::post('/checkout/invoice', [CheckoutControllerV2::class, 'checkoutInvoice'])
        ->name('invoice');


    /*
    |--------------------------------------------------------------------------
    | PAYMENT ROUTES
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | M-PESA CALLBACKS (Safaricom only)
    |--------------------------------------------------------------------------
    | The addresses MpesaService::callbackUrl() gives Safaricom:
    | {MPESA_CALLBACK_BASE}/pay/hook/{stk|c2b/validate|c2b/confirm}/{MPESA_CALLBACK_SECRET}
    | Guarded by VerifySafaricomCallback (secret + Safaricom IP ranges), no CSRF (bootstrap/app.php).
    | No "mpesa" / "safaricom" in these paths: Daraja rejects such callback URLs.
    */
    Route::prefix('pay/hook')
        ->middleware(\App\Http\Middleware\VerifySafaricomCallback::class)
        ->group(function () {
            Route::post('/stk/{key}', [MpesaPaymentController::class, 'callback'])->name('pay.hook.stk');
            Route::post('/c2b/validate/{key}', [MpesaC2BPaymentController::class, 'validatePayment'])->name('pay.hook.c2b.validate');
            Route::post('/c2b/confirm/{key}', [MpesaC2BPaymentController::class, 'confirmPayment'])->name('pay.hook.c2b.confirm');
        });

    Route::prefix('payment')->group(function () {

        /*
        |--------------------------------------------------------------------------
        | M-PESA
        |--------------------------------------------------------------------------
        */

        Route::get('/mpesa/{invoice}', [PaymentController::class, 'mpesa'])
            ->name('payment.mpesa');

        Route::post('/mpesa/stk-push', [MpesaPaymentController::class, 'stkPush'])
            ->name('payment.mpesa.stk');

        // Safaricom only (secret key in the URL + Safaricom IP ranges)
        // (older address with ?key=…; new prompts use /pay/hook/stk/{key} below)
        Route::post('/mpesa/callback', [MpesaPaymentController::class, 'callback'])
            ->middleware(\App\Http\Middleware\VerifySafaricomCallback::class)
            ->name('payment.mpesa.callback');

        Route::get('/mpesa/status', [MpesaPaymentController::class, 'status'])
            ->name('payment.mpesa.status');

        Route::post('/mpesa/c2b/validation', [MpesaC2BPaymentController::class, 'validatePayment'])
            ->middleware(\App\Http\Middleware\VerifySafaricomCallback::class);

        Route::post('/mpesa/c2b/confirmation', [MpesaC2BPaymentController::class, 'confirmPayment'])
            ->middleware(\App\Http\Middleware\VerifySafaricomCallback::class);

        // set-up / testing tools: never reachable on a live server
        if (app()->environment('local')) {
            Route::post('/mpesa/c2b/register', [MpesaC2BPaymentController::class, 'register']);

            Route::post('/mpesa/c2b/simulate', [MpesaC2BPaymentController::class, 'simulate']);
        }


        /*
        |--------------------------------------------------------------------------
        | CARD / CASH
        |--------------------------------------------------------------------------
        */

        Route::get('/card', [PaymentController::class, 'card'])
            ->name('payment.card');

        Route::get('/cash', [PaymentController::class, 'cash'])
            ->name('payment.cash');
    });


    Route::get('/payment/status/{invoice:uuid}', [StatusController::class, 'status'])
        ->name('payment.status');


    /*
    |--------------------------------------------------------------------------
    | CUSTOMER ORDER ROUTES
    |--------------------------------------------------------------------------
    */

    Route::prefix('orders')->group(function () {

        Route::get('/{order:uuid}/placed', [OrderController::class, 'orderPlaced'])
            ->name('orders.placed');
    });


    /*
    |--------------------------------------------------------------------------
    | HOME CITY ROUTES
    |--------------------------------------------------------------------------
    */

    Route::prefix('home-city')->group(function () {

        Route::get('/', [PropertyController::class, 'index'])
            ->name('homecity.index');

        Route::get('/property/{id}', [PropertyController::class, 'viewListing'])
            ->name('homecity.listing.view');

        // listings nearest to the visitor's location; listers and each lister's listings
        Route::get('/near-me', [PropertyController::class, 'near'])
            ->name('homecity.near');
        Route::get('/listers', [PropertyController::class, 'listers'])
            ->name('homecity.listers');
        Route::get('/listers/{account}', [PropertyController::class, 'lister'])
            ->where('account', '[A-Za-z0-9_-]+')
            ->name('homecity.lister');

        // "Book a viewing" (BookingController; the lister confirms it in the business app)
        Route::post('/property/{id}/viewing', [\App\Http\Controllers\Web\BookingController::class, 'storeViewing'])
            ->whereNumber('id')->middleware('throttle:10,1')
            ->name('homecity.viewing');
    });


    /*
    |--------------------------------------------------------------------------
    | HOME MARKET ROUTES
    |--------------------------------------------------------------------------
    */

    Route::prefix('home-market')->group(function () {

        // categories and offers (Web\Concerns\ShopPages)
        Route::get('/category/{id}', [ItemsController::class, 'category'])->whereNumber('id')->name('homemarket.category');
        Route::get('/deals', [ItemsController::class, 'deals'])->name('homemarket.deals');
        Route::get('/online-exclusives', [ItemsController::class, 'exclusives'])->name('homemarket.exclusives');
        Route::get('/shops', [ItemsController::class, 'shops'])->name('homemarket.shops');
        Route::get('/shops/{account}', [ItemsController::class, 'shop'])->where('account', '[A-Za-z0-9_-]+')->name('homemarket.shop');

        Route::get('/', [ItemsController::class, 'index'])
            ->name('homemarket.home');

        Route::get('/product/viewItem', fn () => view('HomeMarket.products.viewItem'))
            ->name('items.view');

        Route::get('/search', [ItemsController::class, 'search'])
            ->name('homemarket.search');

        Route::get('/product/viewItem/{inventoryId}', [ItemsController::class, 'ViewItem'])
            ->name('item.view');
    });


    /*
    |--------------------------------------------------------------------------
    | LIQUOR HUB ROUTES (same structure as Home Market)
    |--------------------------------------------------------------------------
    */

    Route::prefix('liquor-hub')->group(function () {

        // categories and offers (Web\Concerns\ShopPages)
        Route::get('/category/{id}', [LiquorItemsController::class, 'category'])->whereNumber('id')->name('liquorhub.category');
        Route::get('/deals', [LiquorItemsController::class, 'deals'])->name('liquorhub.deals');
        Route::get('/online-exclusives', [LiquorItemsController::class, 'exclusives'])->name('liquorhub.exclusives');
        Route::get('/shops', [LiquorItemsController::class, 'shops'])->name('liquorhub.shops');
        Route::get('/shops/{account}', [LiquorItemsController::class, 'shop'])->where('account', '[A-Za-z0-9_-]+')->name('liquorhub.shop');

        Route::get('/', [LiquorItemsController::class, 'index'])
            ->name('liquorhub.home');

        Route::get('/search', [LiquorItemsController::class, 'search'])
            ->name('liquorhub.search');

        Route::get('/product/viewItem/{inventoryId}', [LiquorItemsController::class, 'ViewItem'])
            ->name('liquorhub.item.view');
    });


    /*
    |--------------------------------------------------------------------------
    | GLAM ROOM ROUTES (beauty - same structure as Home Market)
    |--------------------------------------------------------------------------
    | ?brand=Maybelline  ?shop_by=skin-type.oily  ?category=3
    */

    Route::prefix('glam-room')->group(function () {

        // categories and offers (Web\Concerns\ShopPages)
        Route::get('/category/{id}', [GlamItemsController::class, 'category'])->whereNumber('id')->name('glamroom.category');
        Route::get('/deals', [GlamItemsController::class, 'deals'])->name('glamroom.deals');
        Route::get('/online-exclusives', [GlamItemsController::class, 'exclusives'])->name('glamroom.exclusives');
        Route::get('/shops', [GlamItemsController::class, 'shops'])->name('glamroom.shops');
        Route::get('/shops/{account}', [GlamItemsController::class, 'shop'])->where('account', '[A-Za-z0-9_-]+')->name('glamroom.shop');

        Route::get('/', [GlamItemsController::class, 'index'])
            ->name('glamroom.home');

        Route::get('/search', [GlamItemsController::class, 'search'])
            ->name('glamroom.search');

        Route::get('/product/viewItem/{inventoryId}', [GlamItemsController::class, 'ViewItem'])
            ->name('glamroom.item.view');
    });


    /*
    |--------------------------------------------------------------------------
    | FARM MARKET ROUTES (fresh produce - same structure as Home Market)
    |--------------------------------------------------------------------------
    | ?category=3  ?organic=1
    */

    Route::prefix('farm-market')->group(function () {

        // categories and offers (Web\Concerns\ShopPages)
        Route::get('/category/{id}', [FarmItemsController::class, 'category'])->whereNumber('id')->name('farmmarket.category');
        Route::get('/deals', [FarmItemsController::class, 'deals'])->name('farmmarket.deals');
        Route::get('/online-exclusives', [FarmItemsController::class, 'exclusives'])->name('farmmarket.exclusives');
        Route::get('/shops', [FarmItemsController::class, 'shops'])->name('farmmarket.shops');
        Route::get('/shops/{account}', [FarmItemsController::class, 'shop'])->where('account', '[A-Za-z0-9_-]+')->name('farmmarket.shop');

        Route::get('/', [FarmItemsController::class, 'index'])
            ->name('farmmarket.home');

        Route::get('/search', [FarmItemsController::class, 'search'])
            ->name('farmmarket.search');

        Route::get('/product/viewItem/{inventoryId}', [FarmItemsController::class, 'ViewItem'])
            ->name('farmmarket.item.view');
    });


    /*
    |--------------------------------------------------------------------------
    | AIRBNB ROUTES (short stays; airbnb database, sample data in config/airbnb.php if it cannot be reached)
    |--------------------------------------------------------------------------
    */

    Route::prefix('airbnb')->group(function () {

        Route::get('/', [\App\Http\Controllers\Web\Airbnb\StayController::class, 'index'])
            ->name('airbnb.index');

        // {id}: "<house>-<unit type>" for stays from the airbnb database, a number for the sample stays
        Route::get('/stay/{id}', [\App\Http\Controllers\Web\Airbnb\StayController::class, 'show'])
            ->where('id', '[0-9]+(-[0-9]+)?')
            ->name('airbnb.stay');

        // "Request to book" (BookingController; the host confirms it in the business app)
        Route::post('/stay/{id}/book', [\App\Http\Controllers\Web\BookingController::class, 'storeStay'])
            ->where('id', '[0-9]+-[0-9]+')->middleware('throttle:10,1')
            ->name('airbnb.book');
    });

    /*
    |--------------------------------------------------------------------------
    | BOOKINGS (Airbnb stays, Home City viewings): open by the signed link, or signed in
    |--------------------------------------------------------------------------
    */

    Route::prefix('bookings')->group(function () {
        Route::get('/{reference}', [\App\Http\Controllers\Web\BookingController::class, 'show'])
            ->where('reference', 'BK-[A-Za-z0-9]{6}')
            ->name('bookings.show');
        Route::post('/{reference}/cancel', [\App\Http\Controllers\Web\BookingController::class, 'cancel'])
            ->where('reference', 'BK-[A-Za-z0-9]{6}')
            ->name('bookings.cancel');
    });


    /*
    |--------------------------------------------------------------------------
    | WATER ROUTES (water database: refills, bottled water, clean water by truck, shops)
    |--------------------------------------------------------------------------
    */

    Route::prefix('water')->controller(\App\Http\Controllers\Web\Water\WaterController::class)->group(function () {

        Route::get('/', 'index')->name('water.index');

        Route::get('/refill', 'refill')->name('water.refill');
        Route::get('/bottled', 'bottled')->name('water.bottled');
        Route::get('/clean-water', 'clean')->name('water.clean');

        Route::get('/shops', 'shops')->name('water.shops');
        Route::get('/shops/{business}', 'shop')->whereNumber('business')->name('water.shop');

        Route::get('/product/{id}', 'show')->whereNumber('id')->name('water.product');
    });


    /*
    |--------------------------------------------------------------------------
    | COOKING GAS ROUTES
    |--------------------------------------------------------------------------
    */

    Route::prefix('gas')->group(function () {

        Route::get('/', [ProductController::class, 'index'])
            ->name('gas.products.index');

        Route::get('/view-gas', function (Request $request) {
            return app(ProductController::class)
                ->viewCylinder($request);
        })->name('gas.cylinder.view');

        Route::get('/product-variant', [ProductController::class, 'variant'])
            ->name('product.variant');

        Route::get('/search', [ProductController::class, 'search'])
            ->name('search');

        // browse pages: all refills (?brand= ?size=), brands, shops nearest first, one shop
        Route::get('/cylinders', [\App\Http\Controllers\Web\CookingGas\GasPagesController::class, 'cylinders'])
            ->name('gas.cylinders');
        Route::get('/brands', [\App\Http\Controllers\Web\CookingGas\GasPagesController::class, 'brands'])
            ->name('gas.brands');
        Route::get('/shops', [\App\Http\Controllers\Web\CookingGas\GasPagesController::class, 'shops'])
            ->name('gas.shops');
        Route::get('/shops/{business}', [\App\Http\Controllers\Web\CookingGas\GasPagesController::class, 'shop'])
            ->whereNumber('business')
            ->name('gas.shop');
    });


    /*
    |--------------------------------------------------------------------------
    | PROFESSIONALS (public): directory, a professional's page, booking them
    |--------------------------------------------------------------------------
    */
    Route::get('/pros', [\App\Http\Controllers\Web\ProsController::class, 'index'])->name('pros.index');
    Route::get('/pros/{account}', [\App\Http\Controllers\Web\ProsController::class, 'show'])
        ->where('account', 'PRO[0-9]+')->name('pros.show');
    Route::post('/pros/{account}/book', [\App\Http\Controllers\Web\ProsController::class, 'book'])
        ->where('account', 'PRO[0-9]+')->middleware('throttle:6,1')->name('pros.book');

    /*
    |--------------------------------------------------------------------------
    | CUSTOMER HUB ROUTES
    |--------------------------------------------------------------------------
    */

    Route::prefix('hub')
        ->middleware('auth:customer')
        ->name('hub.')
        ->group(function () {

            // notifications (the bell): open one, mark all read
            Route::get('/notifications/{notification}', [\App\Http\Controllers\Web\Hub\NotificationController::class, 'open'])
                ->whereNumber('notification')->name('notifications.open');
            Route::post('/notifications/read', [\App\Http\Controllers\Web\Hub\NotificationController::class, 'readAll'])
                ->name('notifications.read');

            Route::get('/home', fn () => view('Hub.index'))
                ->name('index');

            Route::get('/orders', [OrderController::class, 'index'])
                ->name('orders');
            Route::get('/orders/{order:uuid}', [OrderController::class, 'show'])
                ->name('orders.show');

            Route::get('/bookings', [\App\Http\Controllers\Web\BookingController::class, 'index'])
                ->name('bookings');

            Route::get('/referrals', [MarketerController::class, 'referrals'])
                ->name('referrals');

            Route::get('/referrals/{referral}', [MarketerController::class, 'referral'])
                ->whereNumber('referral')
                ->name('referrals.show');

            // leads: businesses a marketer suggests (marketers only; Hub\LeadController)
            Route::get('/leads', [\App\Http\Controllers\Web\Hub\LeadController::class, 'index'])
                ->name('leads');
            Route::get('/leads/new', [\App\Http\Controllers\Web\Hub\LeadController::class, 'create'])
                ->name('leads.create');
            Route::post('/leads', [\App\Http\Controllers\Web\Hub\LeadController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('leads.store');
            Route::get('/leads/{lead}', [\App\Http\Controllers\Web\Hub\LeadController::class, 'show'])
                ->whereNumber('lead')
                ->name('leads.show');

            Route::get('/account', [ProfileController::class, 'index'])
                ->name('account.index');

            Route::put('/account/update', [ProfileController::class, 'updateAccount'])
                ->name('account.update');

            Route::post('/account/photo', [ProfileController::class, 'updatePhoto'])
                ->middleware('throttle:10,1')
                ->name('account.photo');

            // change password, its own page like Settings > Password in the app (ProfileController)
            Route::get('/account/password', [ProfileController::class, 'editPassword'])
                ->name('account.password.edit');
            Route::put('/account/password', [ProfileController::class, 'updatePassword'])
                ->middleware('throttle:6,1')
                ->name('account.password');

            Route::get('/account/join-team', fn () => view('Hub.joinTeam'))
                ->name('account.join-team');


            /*
            |--------------------------------------------------------------------------
            | MARKETER
            |--------------------------------------------------------------------------
            */

            Route::get('/team/marketer', [MarketerController::class, 'marketer'])
                ->name('account.marketer.index');

            Route::get('/team/join', [MarketerController::class, 'joinMarketing'])
                ->name('account.marketer.join');

            Route::post('/marketer/store', [MarketerController::class, 'storeMarketer'])
                ->name('marketer.store');
            
            Route::get('/team/marketer/edit', [MarketerController::class, 'editMarketer'])
                ->name('account.marketer.edit');

            Route::put('/team/marketer', [MarketerController::class, 'updateMarketer'])
                ->name('account.marketer.update');



            /*
            |--------------------------------------------------------------------------
            | RIDER APPLICATION
            |--------------------------------------------------------------------------
            */
                                                
            Route::get('/team/rider', [RiderController::class, 'riderAccount'])
                ->name('account.rider.index');

            Route::get('/team/rider/edit', [RiderController::class, 'editRider'])
                ->name('account.rider.edit');

            Route::put('/team/rider', [RiderController::class, 'updateRider'])
                ->name('account.rider.update');



            Route::get('/team/rider-application', [RiderController::class, 'riderApplication'])
                ->name('account.rider.application');

            Route::post('/rider-application/apply', [RiderController::class, 'apply'])
                ->name('account.rider.apply');

            Route::get('/team/rider-application/view', [RiderController::class, 'viewApplication'])
                ->name('account.rider.view');

            // changes to the application (details always; photos only until it is approved)
            Route::post('/team/rider-application/update', [RiderController::class, 'updateApplication'])
                ->name('account.rider.application.update');

            /*
            |--------------------------------------------------------------------------
            | PROFESSIONAL: profile (Hub\ProfessionalController) and jobs (bookings)
            |--------------------------------------------------------------------------
            */
            Route::get('/team/professional', [\App\Http\Controllers\Web\Hub\ProfessionalController::class, 'index'])
                ->name('account.professional.index');
            Route::get('/team/professional/profile', [\App\Http\Controllers\Web\Hub\ProfessionalController::class, 'form'])
                ->name('account.professional.form');
            Route::post('/team/professional/profile', [\App\Http\Controllers\Web\Hub\ProfessionalController::class, 'save'])
                ->middleware('throttle:10,1')->name('account.professional.save');
            Route::get('/jobs', [\App\Http\Controllers\Web\Hub\ProfessionalController::class, 'jobs'])
                ->name('jobs');
            Route::get('/jobs/{job}', [\App\Http\Controllers\Web\Hub\ProfessionalController::class, 'job'])
                ->whereNumber('job')->name('jobs.show');
            Route::patch('/jobs/{job}', [\App\Http\Controllers\Web\Hub\ProfessionalController::class, 'updateJob'])
                ->whereNumber('job')->name('jobs.update');

            /*
            |--------------------------------------------------------------------------
            | FINANCE
            |--------------------------------------------------------------------------
            */
            // rider payouts and marketer commission payouts (finance database)
            Route::get('/account/finance', [\App\Http\Controllers\Web\Hub\FinanceController::class, 'index'])
                ->name('account.finance');

            /*
            |--------------------------------------------------------------------------
            | DELIVERIES
            |--------------------------------------------------------------------------
            */

            Route::get('/deliveries', [DeliveryController::class, 'deliveries'])
                ->name('deliveries');

            Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])
                ->whereNumber('delivery')
                ->name('deliveries.show');

            Route::get('/navigate/map', [RiderLocationController::class, 'navigate'])
                ->name('navigate.map');

            Route::get('/navigate/{delivery}', [RiderLocationController::class, 'navigate'])
                ->whereNumber('delivery')
                ->name('navigate');


            /*
            |--------------------------------------------------------------------------
            | RIDER DELIVERY REQUEST
            |--------------------------------------------------------------------------
            */

            Route::get('/rider/delivery/request', [RiderController::class, 'pendingRequest']);
        });


    /*
    |--------------------------------------------------------------------------
    | RIDER / DELIVERY ROUTES
    |--------------------------------------------------------------------------
    */

    Route::middleware('auth:customer')->group(function () {

        Route::post('/rider/location/update', [RiderLocationController::class, 'updateRiderLocation'])
            ->name('account.riderLocation.update');

        Route::post('/rider/status/update', [RiderLocationController::class, 'updateStatus'])
            ->name('account.riderStatus.update');

        Route::get('/rider/status', [RiderLocationController::class, 'getStatus'])
            ->name('account.riderStatus.get');

        Route::get('/rider/init', [RiderLocationController::class, 'init']);

        Route::get('/rider/delivery/request', [RiderController::class, 'pendingRequest']);

        Route::post('/rider/delivery/{request}/accept', [RiderController::class, 'acceptDelivery'])
            ->name('rider.delivery.accept');

        Route::get('/rider/active-delivery', [RiderController::class, 'activeDelivery'])
            ->name('rider.active.delivery');

        Route::post('/rider/delivery/{delivery}/arrived-shop', [RiderController::class, 'arrivedAtShop'])
            ->name('rider.delivery.arrived-shop');

        Route::post('/rider/delivery/{delivery}/pickup', [RiderController::class, 'pickupDelivery'])
            ->name('rider.delivery.pickup');

        Route::post('/rider/delivery/{delivery}/start', [RiderController::class, 'startDelivery'])
            ->name('rider.delivery.start');

        // the delivery map's road route: motorbike, the shortest (same as the app's /api/v1/rider/route)
        Route::get('/rider/route', [\App\Http\Controllers\Api\V1\RiderController::class, 'route'])
            ->middleware('throttle:30,1')
            ->name('rider.route.web');

        // the delivery map: where a delivery is up to, and handing the order to the customer
        Route::get('/rider/delivery/{delivery}/state', [RiderController::class, 'deliveryState'])
            ->name('rider.delivery.state');

        Route::post('/rider/delivery/{delivery}/deliver', [RiderController::class, 'completeDelivery'])
            ->name('rider.delivery.deliver');
    });


    /*
    |--------------------------------------------------------------------------
    | PUBLIC LOCATION / ADDRESS ROUTES
    |--------------------------------------------------------------------------
    */

    Route::get('/locations/countries', [LocationController::class, 'getCountries']);

    Route::get('/locations/counties', [LocationController::class, 'getCounties']);

    Route::get('/locations/counties/{id}', [LocationController::class, 'getCounties']);

    Route::get('/locations/towns/{id}', [LocationController::class, 'getTowns']);

    Route::get('/locations/places/{id}', [LocationController::class, 'getPlaces']);


    /*
    |--------------------------------------------------------------------------
    | NEW MARKETS: public pages, no login (config/newmarkets.php)
    |--------------------------------------------------------------------------
    | Foods, Furniture, Builders Point, Electricals, Kitchenware, Electronics,
    | Phones, Computers (shops) and Car Hire, Heavy Machines (fleets).
    | /{link} · /{link}/c/{category} · /{link}/shop/{account} · /{link}/p/{token} · /{link}/u/{token}
    */
    Route::prefix('{link}')
        ->where(['link' => implode('|', array_map('preg_quote', array_keys(config('newmarkets.markets', [])))) ?: '__none__'])
        ->controller(\App\Http\Controllers\Web\Markets\MarketFrontController::class)
        ->group(function () {
            Route::get('/', 'home')->name('markets.home');
            Route::get('/c/{slug}', 'category')->where('slug', '[a-z0-9-]+')->name('markets.category');
            Route::get('/shop/{account}', 'shop')->where('account', '[A-Za-z0-9_-]+')->name('markets.shop');
            Route::get('/p/{token}', 'product')->where('token', '[a-z0-9]{6,24}')->name('markets.product');
            Route::get('/u/{token}', 'unit')->where('token', '[a-z0-9]{6,24}')->name('markets.unit');
        });

    /*
    |--------------------------------------------------------------------------
    | SUBDIVISION WEBLINK
    |--------------------------------------------------------------------------
    |
    | IMPORTANT:
    | This wildcard route MUST remain near the bottom.
    |
    | It matches any single-segment URL such as:
    |
    | /delivery-location
    | /something
    | /another-subdivision
    |
    | All specific single-segment routes must therefore be registered
    | BEFORE this route.
    |
    */

    Route::get('/{weblink}', [SubdivisionsController::class, 'handleWeblink'])
        ->name('subdivision.route');

