<?php

/*
| CVs (M2 Stage 7, D-094), under /api/v1 (included from routes/api.php).
| Every route acts only on the signed-in user's own CVs (404 otherwise).
*/

use App\Modules\Cvs\Http\Controllers\CvController;
use App\Modules\Cvs\Http\Controllers\CvUploadController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.cvs.')->group(function () {
    Route::get('me/cvs', [CvController::class, 'index'])->name('index');
    Route::get('me/cvs/{cv}', [CvController::class, 'show'])->whereUuid('cv')->name('show');
    Route::get('me/cvs/{cv}/preview', [CvController::class, 'preview'])->whereUuid('cv')->name('preview');
    Route::get('me/cvs/{cv}/versions', [CvController::class, 'versions'])->whereUuid('cv')->name('versions');
    Route::get('me/cvs/{cv}/versions/{version}', [CvController::class, 'showVersion'])->whereUuid('cv')->whereNumber('version')->name('versions.show');

    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/cvs', [CvController::class, 'store'])->name('store');
        Route::patch('me/cvs/{cv}', [CvController::class, 'update'])->whereUuid('cv')->name('update');
        Route::delete('me/cvs/{cv}', [CvController::class, 'destroy'])->whereUuid('cv')->name('destroy');
        Route::post('me/cvs/{cv}/refresh', [CvController::class, 'refresh'])->whereUuid('cv')->name('refresh');
        Route::post('me/cvs/{cv}/duplicate', [CvController::class, 'duplicate'])->whereUuid('cv')->name('duplicate');
        Route::post('me/cvs/{cv}/versions', [CvController::class, 'saveVersion'])->whereUuid('cv')->name('versions.store');
        Route::put('me/cvs/{cv}/versions/{version}/primary', [CvController::class, 'setPrimary'])
            ->whereUuid('cv')->whereNumber('version')->name('versions.primary');
        Route::delete('me/cvs/{cv}/versions/{version}', [CvController::class, 'destroyVersion'])
            ->whereUuid('cv')->whereNumber('version')->name('versions.destroy');
    });

    // Uploaded CVs (7.3): checked for viruses before they become a version.
    Route::post('me/cvs/upload', [CvUploadController::class, 'store'])->middleware('throttle:documents-upload')->name('upload');
    Route::post('me/cvs/{cv}/upload', [CvUploadController::class, 'storeVersion'])->whereUuid('cv')->middleware('throttle:documents-upload')->name('upload.version');

    // Downloads (7.2): a 5-minute signed link that also requires the owner's session.
    Route::post('me/cvs/{cv}/versions/{version}/download', [CvController::class, 'download'])
        ->whereUuid('cv')->whereNumber('version')->middleware('throttle:cv-downloads')->name('versions.download');
    Route::get('cvs/{cv}/versions/{version}/content', [CvController::class, 'content'])
        ->whereUuid('cv')->whereNumber('version')->middleware(['signed', 'throttle:cv-downloads'])->name('content');
});
