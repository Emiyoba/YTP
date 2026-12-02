<?php

use App\Modules\Registry\Http\Controllers\RegistryAccessLogController;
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

// 8.3: the registry access log (staff with registry.audit.view; every view is recorded).
Route::get('admin/registry/access-log', [RegistryAccessLogController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:registry.audit.view'])
    ->name('api.v1.registry.access-log');

// 8.3: a young person's own access history (role, time, resource and reason; never the staff account).
Route::get('me/registry-access', [RegistryAccessLogController::class, 'mine'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])
    ->name('api.v1.me.registry-access');
