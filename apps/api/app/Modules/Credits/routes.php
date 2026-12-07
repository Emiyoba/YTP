<?php

use App\Modules\Credits\Http\Controllers\CreditController;
use App\Modules\Payments\Http\Middleware\PaymentUserFeatures;
use Illuminate\Support\Facades\Route;

/*
| M4.3 credits (M4_PLAN, D-115). The person's own balance and history, read only, while the
| user-facing payment features are switched on (F10).
*/

Route::middleware([PaymentUserFeatures::class, 'auth:sanctum', 'active', 'verified', 'throttle:credits-read'])
    ->get('me/credits', [CreditController::class, 'show'])
    ->name('api.v1.me.credits');
