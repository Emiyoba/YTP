<?php

use App\Modules\Learning\Http\Controllers\AdminCategoryController as Categories;
use App\Modules\Learning\Http\Controllers\AdminProviderController as AdminProviders;
use App\Modules\Learning\Http\Controllers\OrganisationLearningController as OrgLearning;
use App\Modules\Learning\Http\Controllers\TrainerProviderController as Trainer;
use Illuminate\Support\Facades\Route;

/*
| M8 Learning Centre (M8_PLAN, M8_1_DESIGN, D-210, D-214). M8.2: learning providers, organisation learning keys
| and course categories. The organisation side sits in the Employer workspace like M7.3 (members still need the
| Employer role); each action checks ownership or the member's learning key.
*/

Route::middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::prefix('learning/provider')->name('api.v1.learning.provider.')->middleware('can:learning.provide')->group(function () {
        Route::get('/', [Trainer::class, 'show'])->name('show');
        Route::middleware('throttle:learning-writes')->group(function () {
            Route::post('/', [Trainer::class, 'store'])->name('store');
            Route::put('/', [Trainer::class, 'update'])->name('update');
            Route::post('withdraw', [Trainer::class, 'withdraw'])->name('withdraw');
        });
    });

    Route::prefix('employer/organisations/{organisation}/learning')->name('api.v1.employer.learning.')
        ->whereUuid('organisation')->middleware('can:workspace.employer.access')->group(function () {
            Route::get('/', [OrgLearning::class, 'show'])->name('show');
            Route::get('keys', [OrgLearning::class, 'keys'])->name('keys');
            Route::middleware('throttle:learning-writes')->group(function () {
                Route::post('provider-request', [OrgLearning::class, 'request'])->name('provider-request');
                Route::put('provider', [OrgLearning::class, 'update'])->name('provider.update');
                Route::post('provider/withdraw', [OrgLearning::class, 'withdraw'])->name('provider.withdraw');
                Route::put('keys/{member}', [OrgLearning::class, 'setKeys'])->whereUuid('member')->name('keys.set');
            });
        });

    Route::prefix('admin/learning')->name('api.v1.admin.learning.')
        ->middleware(['can:workspace.admin.access', 'can:learning.providers.manage'])->group(function () {
            Route::get('providers', [AdminProviders::class, 'index'])->name('providers.index');
            Route::get('providers/{provider}', [AdminProviders::class, 'show'])->whereUuid('provider')->name('providers.show');
            Route::post('providers/{provider}/approve', [AdminProviders::class, 'approve'])->whereUuid('provider')->name('providers.approve');
            Route::post('providers/{provider}/refuse', [AdminProviders::class, 'refuse'])->whereUuid('provider')->name('providers.refuse');
            Route::post('providers/{provider}/suspend', [AdminProviders::class, 'suspend'])->whereUuid('provider')->name('providers.suspend');
            Route::post('providers/{provider}/reinstate', [AdminProviders::class, 'reinstate'])->whereUuid('provider')->name('providers.reinstate');
            Route::get('categories', [Categories::class, 'index'])->name('categories.index');
            Route::post('categories', [Categories::class, 'store'])->name('categories.store');
            Route::put('categories/{category}', [Categories::class, 'update'])->whereUuid('category')->name('categories.update');
        });
});
