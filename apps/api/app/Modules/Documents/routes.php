<?php

/*
| Private documents (M2 Stage 6, D-088), under /api/v1 (included from routes/api.php).
| Every `me/*` route acts only on the signed-in user's own documents (404 otherwise).
| Document ids are constrained to UUIDs on every route.
*/

use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Documents\Http\Controllers\EvidenceController;
use App\Modules\Documents\Services\EvidenceLinks;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.documents.')->group(function () {
    Route::get('me/documents', [DocumentController::class, 'index'])->name('index');
    Route::post('me/documents', [DocumentController::class, 'store'])->middleware('throttle:documents-upload')->name('store');

    Route::middleware('throttle:talent-profile')->group(function () {
        Route::delete('me/documents/{document}', [DocumentController::class, 'destroy'])->whereUuid('document')->name('destroy');
        Route::post('me/documents/{document}/download', [DocumentController::class, 'download'])->whereUuid('document')->name('download');
        Route::post('me/documents/{document}/retry', [DocumentController::class, 'retry'])->whereUuid('document')->name('retry');

        // Evidence links (6.3): attach or detach one of the user's clean documents on one of their records.
        Route::put('me/talent/{collection}/{record}/evidence/{document}', [EvidenceController::class, 'attach'])
            ->whereIn('collection', array_keys(EvidenceLinks::COLLECTIONS))->whereUuid(['record', 'document'])->name('evidence.attach');
        Route::delete('me/talent/{collection}/{record}/evidence/{document}', [EvidenceController::class, 'detach'])
            ->whereIn('collection', array_keys(EvidenceLinks::COLLECTIONS))->whereUuid(['record', 'document'])->name('evidence.detach');
    });

    // The download itself: a signed, 5-minute link that also requires the owner's session.
    Route::get('documents/{document}/content', [DocumentController::class, 'content'])
        ->whereUuid('document')->middleware('signed')->name('content');
});
