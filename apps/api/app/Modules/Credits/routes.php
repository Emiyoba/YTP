<?php

use App\Modules\Credits\Http\Controllers\CreditController;
use App\Modules\Credits\Http\Controllers\CreditPurchaseController;
use App\Modules\Payments\Http\Middleware\PaymentUserFeatures;
use Illuminate\Support\Facades\Route;

/*
| M4.3–M4.4 credits (M4_PLAN, D-115, D-119, D-120). The person's own balance and history (read only),
| the credit packages and buying credits, while the user-facing payment features are on (F10).
*/

Route::middleware([PaymentUserFeatures::class, 'auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('me/credits', [CreditController::class, 'show'])->middleware('throttle:credits-read')->name('api.v1.me.credits');
    Route::get('credits/packages', [CreditPurchaseController::class, 'packages'])->middleware('throttle:credits-read')->name('api.v1.credits.packages');
    Route::post('me/credits/purchases', [CreditPurchaseController::class, 'store'])->middleware('throttle:credit-purchases')->name('api.v1.me.credits.purchase');
});
