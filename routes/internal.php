<?php

/*
| hub -> smartmarket, signed with HUB_PAY_SECRET. Loaded outside the web group
| (bootstrap/app.php): no session, no CSRF.
*/

use App\Http\Controllers\Internal\OrderPlacementController;
use App\Http\Middleware\VerifyHubSignature;
use Illuminate\Support\Facades\Route;

Route::prefix('internal')->middleware([VerifyHubSignature::class, 'throttle:300,1'])->group(function () {
    Route::post('orders/place', [OrderPlacementController::class, 'place'])->name('internal.orders.place');
});
