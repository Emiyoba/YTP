<?php

/*
| Talent module routes, under /api/v1 (included from routes/api.php).
| M2 Stage 2: personal profile, privacy and consent, reference data.
| Every `me/*` route acts only on the signed-in user's own data.
*/

use App\Modules\Talent\Http\Controllers\CertificationController;
use App\Modules\Talent\Http\Controllers\EducationController;
use App\Modules\Talent\Http\Controllers\PrivacyController;
use App\Modules\Talent\Http\Controllers\ReferenceController;
use App\Modules\Talent\Http\Controllers\TalentLanguageController;
use App\Modules\Talent\Http\Controllers\TalentProfileController;
use App\Modules\Talent\Http\Controllers\TalentSkillController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->prefix('reference')->name('api.v1.reference.')->group(function () {
    Route::get('industries', [ReferenceController::class, 'industries'])->name('industries');
    Route::get('provinces', [ReferenceController::class, 'provinces'])->name('provinces');
    Route::get('languages', [ReferenceController::class, 'languages'])->name('languages');
    Route::get('countries', [ReferenceController::class, 'countries'])->name('countries');
    // Stage 4.1: skills catalogue (D-055, D-056, D-072).
    Route::get('skill-categories', [ReferenceController::class, 'skillCategories'])->name('skill-categories');
    Route::get('skills', [ReferenceController::class, 'skills'])->middleware('throttle:reference-search')->name('skills');
});

// Record ids are UUIDs; anything else is "not found".
Route::pattern('education', '[0-9a-fA-F-]{36}');
Route::pattern('certification', '[0-9a-fA-F-]{36}');
Route::pattern('skill', '[0-9a-fA-F-]{36}');
Route::pattern('language', '[0-9a-fA-F-]{36}');

Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.talent.')->group(function () {
    Route::get('me/talent-profile', [TalentProfileController::class, 'show'])->name('profile.show');
    Route::put('me/talent-profile', [TalentProfileController::class, 'save'])->middleware('throttle:talent-profile')->name('profile.save');
    Route::get('me/talent/completeness', [TalentProfileController::class, 'completeness'])->name('completeness');

    Route::get('me/privacy', [PrivacyController::class, 'show'])->name('privacy.show');
    Route::put('me/privacy', [PrivacyController::class, 'update'])->middleware('throttle:talent-privacy')->name('privacy.update');
    Route::get('me/consents', [PrivacyController::class, 'consents'])->name('consents');

    // Stage 3: education and certifications (D-048). Owner-scoped; writes share
    // the profile rate limit.
    Route::get('me/talent/education', [EducationController::class, 'index'])->name('education.index');
    Route::get('me/talent/certifications', [CertificationController::class, 'index'])->name('certifications.index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/education', [EducationController::class, 'store'])->name('education.store');
        Route::put('me/talent/education/order', [EducationController::class, 'reorder'])->name('education.order');
        Route::patch('me/talent/education/{education}', [EducationController::class, 'update'])->name('education.update');
        Route::delete('me/talent/education/{education}', [EducationController::class, 'destroy'])->name('education.destroy');

        Route::post('me/talent/certifications', [CertificationController::class, 'store'])->name('certifications.store');
        Route::put('me/talent/certifications/order', [CertificationController::class, 'reorder'])->name('certifications.order');
        Route::patch('me/talent/certifications/{certification}', [CertificationController::class, 'update'])->name('certifications.update');
        Route::delete('me/talent/certifications/{certification}', [CertificationController::class, 'destroy'])->name('certifications.destroy');
    });

    // Stage 4.1: skills and languages (D-057, D-058, D-064, D-065, D-069).
    // Individual record endpoints; catalogue or custom entries, no approval step.
    Route::get('me/talent/skills', [TalentSkillController::class, 'index'])->name('skills.index');
    Route::get('me/talent/languages', [TalentLanguageController::class, 'index'])->name('languages.index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/skills', [TalentSkillController::class, 'store'])->name('skills.store');
        Route::patch('me/talent/skills/{skill}', [TalentSkillController::class, 'update'])->name('skills.update');
        Route::delete('me/talent/skills/{skill}', [TalentSkillController::class, 'destroy'])->name('skills.destroy');

        Route::post('me/talent/languages', [TalentLanguageController::class, 'store'])->name('languages.store');
        Route::put('me/talent/languages/order', [TalentLanguageController::class, 'reorder'])->name('languages.order');
        Route::patch('me/talent/languages/{language}', [TalentLanguageController::class, 'update'])->name('languages.update');
        Route::delete('me/talent/languages/{language}', [TalentLanguageController::class, 'destroy'])->name('languages.destroy');
    });
});
