<?php

use App\Modules\Finance\Http\Controllers\FinanceController;
use App\Modules\Finance\Http\Controllers\PriceController;
use App\Modules\Finance\Http\Controllers\ReconciliationController;
use Illuminate\Support\Facades\Route;

/*
| M4.5 finance administration (M4_PLAN §M4.5, D-115 F7, D-121). YTP Finance Officer and Super
| Administrator. Each route also needs its own permission; nobody decides their own request.
*/

Route::prefix('admin/finance')->name('api.v1.admin.finance.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'throttle:finance'])
    ->group(function () {
        Route::middleware('can:payments.view_all')->group(function () {
            Route::get('payments', [FinanceController::class, 'payments'])->name('payments.index');
            Route::get('payments/{payment}', [FinanceController::class, 'showPayment'])->whereUuid('payment')->name('payments.show');
            Route::get('requests', [FinanceController::class, 'pending'])->name('requests.index');
        });
        Route::middleware('can:payments.refund')->group(function () {
            Route::post('payments/{payment}/refunds', [FinanceController::class, 'requestRefund'])->whereUuid('payment')->name('refunds.store');
            Route::post('payments/{payment}/reversals', [FinanceController::class, 'recordReversal'])->whereUuid('payment')->name('reversals.store');
        });
        Route::get('people/{user}/credits', [FinanceController::class, 'credits'])->whereUuid('user')->middleware('can:credits.view_all')->name('credits.show');
        // The controller checks credits.award or credits.adjust for the kind asked for.
        Route::post('credit-requests', [FinanceController::class, 'requestCredits'])->name('credit-requests.store');
        Route::post('credit-requests/{creditRequest}/cancel', [FinanceController::class, 'cancelCredits'])->whereUuid('creditRequest')->name('credit-requests.cancel');
        Route::middleware('can:finance.approve')->group(function () {
            Route::post('refunds/{refund}/{decision}', [FinanceController::class, 'decideRefund'])->whereUuid('refund')->whereIn('decision', ['approve', 'reject'])->name('refunds.decide');
            Route::post('credit-requests/{creditRequest}/{decision}', [FinanceController::class, 'decideCredits'])->whereUuid('creditRequest')->whereIn('decision', ['approve', 'reject'])->name('credit-requests.decide');
        });
        // M4.8 (D-124): packages and prices. Seeing them needs credits.prices.manage or credits.view_all
        // (checked by the controller); changes need a second person with finance.approve (P1).
        Route::get('packages', [PriceController::class, 'index'])->name('packages.index');
        Route::middleware('can:credits.prices.manage')->group(function () {
            Route::post('price-requests', [PriceController::class, 'store'])->name('price-requests.store');
            Route::post('price-requests/{priceRequest}/cancel', [PriceController::class, 'cancel'])->whereUuid('priceRequest')->name('price-requests.cancel');
            Route::post('packages/{package}/withdraw', [PriceController::class, 'withdraw'])->whereUuid('package')->name('packages.withdraw');
        });
        Route::post('price-requests/{priceRequest}/{decision}', [PriceController::class, 'decide'])->middleware('can:finance.approve')->whereUuid('priceRequest')->whereIn('decision', ['approve', 'reject'])->name('price-requests.decide');
        Route::middleware('can:finance.reconcile')->group(function () {
            Route::get('reconciliation', [ReconciliationController::class, 'index'])->name('reconciliation.index');
            Route::post('reconciliation/run', [ReconciliationController::class, 'run'])->middleware('throttle:finance-reconcile')->name('reconciliation.run');
            Route::post('reconciliation/findings/{finding}/resolve', [ReconciliationController::class, 'resolve'])->whereUuid('finding')->name('reconciliation.resolve');
        });
    });
