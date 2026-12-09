<?php

use App\Modules\Entitlements\Http\Controllers\AdminEntitlementController as Admin;
use App\Modules\Entitlements\Http\Controllers\AllowanceController;
use Illuminate\Support\Facades\Route;

/*
| M5a (M5A_PLAN, D-139): allowances. Staff screens under Administration → Finance → Entitlements
| (entitlements.view to see, entitlements.grants.manage to act, finance.approve and a different person
| to approve); an organisation's members see its allowances and may ask for more; a person sees their own.
*/

Route::prefix('admin/entitlements')->name('api.v1.admin.entitlements.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:entitlements.view', 'throttle:finance'])
    ->group(function () {
        Route::get('/', [Admin::class, 'index'])->name('index');
        Route::get('grants', [Admin::class, 'grants'])->name('grants.index');
        Route::get('agreements', [Admin::class, 'agreements'])->name('agreements.index');
        Route::get('agreements/{agreement}', [Admin::class, 'showAgreement'])->whereUuid('agreement')->name('agreements.show');
        Route::get('requests', [Admin::class, 'requests'])->name('requests.index');
        Route::get('organisations', [Admin::class, 'organisations'])->name('organisations.index');
        Route::get('report', [Admin::class, 'report'])->name('report');

        Route::middleware('can:entitlements.grants.manage')->group(function () {
            Route::post('grants', [Admin::class, 'storeGrant'])->name('grants.store');
            Route::post('grants/{grant}/cancel', [Admin::class, 'cancelGrant'])->whereUuid('grant')->name('grants.cancel');
            Route::post('grants/{grant}/revoke', [Admin::class, 'revokeGrant'])->whereUuid('grant')->name('grants.revoke');
            Route::post('agreements', [Admin::class, 'storeAgreement'])->name('agreements.store');
            Route::post('agreements/{agreement}/withdraw', [Admin::class, 'withdrawAgreement'])->whereUuid('agreement')->name('agreements.withdraw');
            Route::post('agreements/{agreement}/organisations', [Admin::class, 'addOrganisations'])->whereUuid('agreement')->name('agreements.organisations.store');
            Route::post('agreements/{agreement}/organisations/{organisation}/remove', [Admin::class, 'removeOrganisation'])->whereUuid(['agreement', 'organisation'])->name('agreements.organisations.remove');
            Route::post('agreements/{agreement}/cancel', [Admin::class, 'requestCancellation'])->whereUuid('agreement')->name('agreements.cancel');
            // Confirming also needs finance.approve (checked by the controller).
            Route::post('agreements/{agreement}/cancellation/{decision}', [Admin::class, 'decideCancellation'])->whereUuid('agreement')->whereIn('decision', ['confirm', 'turn-down'])->name('agreements.cancellation');
            Route::post('requests/{entitlementRequest}/decline', [Admin::class, 'declineRequest'])->whereUuid('entitlementRequest')->name('requests.decline');
        });
        Route::middleware('can:finance.approve')->group(function () {
            Route::post('grants/{grant}/{decision}', [Admin::class, 'decideGrant'])->whereUuid('grant')->whereIn('decision', ['approve', 'reject'])->name('grants.decide');
            Route::post('agreements/{agreement}/{decision}', [Admin::class, 'decideAgreement'])->whereUuid('agreement')->whereIn('decision', ['approve', 'reject'])->name('agreements.decide');
        });
    });

Route::prefix('employer/organisations/{organisation}/allowances')->name('api.v1.employer.allowances.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->whereUuid('organisation')
    ->group(function () {
        Route::get('/', [AllowanceController::class, 'organisation'])->name('show');
        Route::middleware('throttle:allowance-requests')->group(function () {
            Route::post('requests', [AllowanceController::class, 'ask'])->name('requests.store');
            Route::post('requests/{entitlementRequest}/withdraw', [AllowanceController::class, 'withdraw'])->whereUuid('entitlementRequest')->name('requests.withdraw');
        });
    });

Route::get('me/entitlements', [AllowanceController::class, 'mine'])->middleware(['auth:sanctum', 'active', 'verified'])->name('api.v1.me.entitlements');
