<?php

use App\Modules\Payments\Http\Controllers\PaymentCallbackController;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Http\Middleware\PaymentUserFeatures;
use Illuminate\Support\Facades\Route;

/*
| M4 payments (M4_PLAN, D-115). The person's own payment routes answer only while the user-facing
| payment features are switched on (F10); provider callbacks answer whenever a gateway is configured.
*/

Route::pattern('payment', '[0-9a-fA-F-]{36}');

Route::post('payments/callbacks/{provider}', PaymentCallbackController::class)
    ->where('provider', '[a-z0-9_-]{1,30}')
    ->middleware('throttle:payment-callbacks')
    ->name('api.v1.payments.callback');

Route::middleware([PaymentUserFeatures::class, 'auth:sanctum', 'active', 'verified'])->name('api.v1.me.payments.')->group(function () {
    Route::get('me/payments', [PaymentController::class, 'index'])->middleware('throttle:payments-read')->name('index');
    Route::get('me/payments/{payment}', [PaymentController::class, 'show'])->middleware('throttle:payments-read')->name('show');
    Route::post('me/payments/{payment}/verify', [PaymentController::class, 'verify'])->middleware('throttle:payment-verify')->name('verify');
});
