<?php

/*
| Talent module routes, under /api/v1 (included from routes/api.php).
| M2 Stage 2: personal profile, privacy and consent, reference data.
| Every `me/*` route acts only on the signed-in user's own data.
*/

use App\Modules\Talent\Http\Controllers\PrivacyController;
use App\Modules\Talent\Http\Controllers\ReferenceController;
use App\Modules\Talent\Http\Controllers\TalentProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->prefix('reference')->name('api.v1.reference.')->group(function () {
    Route::get('industries', [ReferenceController::class, 'industries'])->name('industries');
    Route::get('provinces', [ReferenceController::class, 'provinces'])->name('provinces');
    Route::get('languages', [ReferenceController::class, 'languages'])->name('languages');
});

Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.talent.')->group(function () {
    Route::get('me/talent-profile', [TalentProfileController::class, 'show'])->name('profile.show');
    Route::put('me/talent-profile', [TalentProfileController::class, 'save'])->middleware('throttle:talent-profile')->name('profile.save');
    Route::get('me/talent/completeness', [TalentProfileController::class, 'completeness'])->name('completeness');

    Route::get('me/privacy', [PrivacyController::class, 'show'])->name('privacy.show');
    Route::put('me/privacy', [PrivacyController::class, 'update'])->middleware('throttle:talent-privacy')->name('privacy.update');
    Route::get('me/consents', [PrivacyController::class, 'consents'])->name('consents');
});
