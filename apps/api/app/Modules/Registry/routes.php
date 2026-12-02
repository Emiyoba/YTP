<?php

use App\Modules\Registry\Http\Controllers\RegistryController;
use Illuminate\Support\Facades\Route;

/*
| Registry access (M2 Stage 8, D-098), under /api/v1 (included from routes/api.php).
| POST for reads: each one carries a reason and creates an access record. The permission is checked
| in the controller (not here) so that refusals are recorded; the admin workspace is required here.
*/

Route::prefix('admin/registry')->name('api.v1.registry.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access'])
    ->group(function () {
        Route::post('search', [RegistryController::class, 'search'])->middleware('throttle:registry-search')->name('search');
        Route::post('{user}/profile-access', [RegistryController::class, 'profile'])
            ->whereUuid('user')->middleware('throttle:registry-profile')->name('profile');
        Route::post('{user}/documents/{document}/access', [RegistryController::class, 'document'])
            ->whereUuid(['user', 'document'])->middleware('throttle:registry-document')->name('document');
        Route::get('documents/{document}/content', [RegistryController::class, 'content'])
            ->whereUuid('document')->middleware(['signed', 'throttle:registry-profile'])->name('document-content');
    });
