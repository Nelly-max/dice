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

        Route::prefix('shops/{shop}')
            ->where(['shop' => 'homemarket|liquorhub|glamroom|farmmarket'])
            ->group(function () {
                Route::get('/', [V1\ShopController::class, 'home'])->name('shop');
                Route::get('/products', [V1\ShopController::class, 'products'])->name('shop.products');
                Route::get('/products/{id}', [V1\ShopController::class, 'show'])->whereNumber('id')->name('shop.product');
                Route::get('/stores', [V1\ShopController::class, 'stores'])->name('shop.stores');
                Route::get('/categories/{id}', [V1\ShopController::class, 'category'])->whereNumber('id')->name('shop.category');
            });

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

            Route::get('/cart', [V1\CartController::class, 'index'])->name('cart');
            Route::get('/cart/count', [V1\CartController::class, 'count'])->name('cart.count');
            Route::post('/cart/items', [V1\CartController::class, 'add'])->name('cart.add');
            Route::patch('/cart/items/{id}', [V1\CartController::class, 'update'])->whereNumber('id')->name('cart.update');
            Route::delete('/cart/items/{id}', [V1\CartController::class, 'remove'])->whereNumber('id')->name('cart.remove');

            Route::post('/checkout/quote', [V1\CheckoutController::class, 'quote'])->name('checkout.quote');
            Route::post('/checkout/invoice', [V1\CheckoutController::class, 'invoice'])->name('checkout.invoice');

            Route::get('/payments/{invoice}', [V1\PaymentController::class, 'show'])->name('payments.show');
            Route::post('/payments/{invoice}/mpesa', [V1\PaymentController::class, 'mpesa'])->name('payments.mpesa');
            Route::get('/payments/{invoice}/status', [V1\PaymentController::class, 'status'])->name('payments.status');

            Route::get('/orders', [V1\OrderController::class, 'index'])->name('orders');
            Route::get('/orders/{uuid}', [V1\OrderController::class, 'show'])->name('orders.show');

            Route::get('/notifications', [V1\OrderController::class, 'notifications'])->name('notifications');
            Route::post('/notifications/read', [V1\OrderController::class, 'readNotifications'])->name('notifications.read');
        });
    });
