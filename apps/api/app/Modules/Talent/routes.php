<?php

/*
| Talent module routes, under /api/v1 (included from routes/api.php).
| M2 Stage 2: personal profile, privacy and consent, reference data.
| Every `me/*` route acts only on the signed-in user's own data.
*/

use App\Modules\Talent\Http\Controllers\CatalogueAdminController;
use App\Modules\Talent\Http\Controllers\CertificationController;
use App\Modules\Talent\Http\Controllers\DataExportController;
use App\Modules\Talent\Http\Controllers\EducationController;
use App\Modules\Talent\Http\Controllers\ExperienceController;
use App\Modules\Talent\Http\Controllers\LinkController;
use App\Modules\Talent\Http\Controllers\ModerationAppealController;
use App\Modules\Talent\Http\Controllers\ModerationIdentityController;
use App\Modules\Talent\Http\Controllers\ModerationRedactionController;
use App\Modules\Talent\Http\Controllers\ModerationRestrictionController;
use App\Modules\Talent\Http\Controllers\OwnerAppealController;
use App\Modules\Talent\Http\Controllers\PrivacyController;
use App\Modules\Talent\Http\Controllers\ProjectController;
use App\Modules\Talent\Http\Controllers\RefereeController;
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
Route::pattern('experience', '[0-9a-fA-F-]{36}');
Route::pattern('project', '[0-9a-fA-F-]{36}');
Route::pattern('link', '[0-9a-fA-F-]{36}');
Route::pattern('skill', '[0-9a-fA-F-]{36}');
Route::pattern('language', '[0-9a-fA-F-]{36}');
Route::pattern('referee', '[0-9a-fA-F-]{36}');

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

    // Stage 5: experience, projects and links (D-084). Owner-scoped; writes
    // share the profile rate limit.
    Route::get('me/talent/experiences', [ExperienceController::class, 'index'])->name('experiences.index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/experiences', [ExperienceController::class, 'store'])->name('experiences.store');
        Route::put('me/talent/experiences/order', [ExperienceController::class, 'reorder'])->name('experiences.order');
        Route::patch('me/talent/experiences/{experience}', [ExperienceController::class, 'update'])->name('experiences.update');
        Route::delete('me/talent/experiences/{experience}', [ExperienceController::class, 'destroy'])->name('experiences.destroy');
    });
    Route::get('me/talent/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::put('me/talent/projects/order', [ProjectController::class, 'reorder'])->name('projects.order');
        Route::patch('me/talent/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('me/talent/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    });
    Route::get('me/talent/links', [LinkController::class, 'index'])->name('links.index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/links', [LinkController::class, 'store'])->name('links.store');
        Route::put('me/talent/links/order', [LinkController::class, 'reorder'])->name('links.order');
        Route::patch('me/talent/links/{link}', [LinkController::class, 'update'])->name('links.update');
        Route::delete('me/talent/links/{link}', [LinkController::class, 'destroy'])->name('links.destroy');
    });

    // Stage 8.4: the young person's own data as JSON (D-098).
    Route::get('me/data-export', DataExportController::class)->middleware('throttle:data-export')->name('data-export');

    // Stage 7.6: referees (D-096). Optional, owner-scoped; writes share the profile rate limit.
    Route::get('me/talent/referees', [RefereeController::class, 'index'])->name('referees.index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/referees', [RefereeController::class, 'store'])->name('referees.store');
        Route::put('me/talent/referees/order', [RefereeController::class, 'reorder'])->name('referees.order');
        Route::patch('me/talent/referees/{referee}', [RefereeController::class, 'update'])->name('referees.update');
        Route::delete('me/talent/referees/{referee}', [RefereeController::class, 'destroy'])->name('referees.destroy');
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

// Stage 4.2: IAZ catalogue administration and anonymous review of custom terms
// (D-056, D-064, D-071). Catalogue data and aggregated counts only: no user,
// profile, document or CV is reachable through these routes.
Route::pattern('skillCategory', '[0-9a-fA-F-]{36}');
Route::pattern('catalogueSkill', '[0-9a-fA-F-]{36}');
Route::pattern('alias', '[0-9a-fA-F-]{36}');
Route::prefix('admin')->name('api.v1.admin.catalogue.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:skills.catalogue.manage', 'throttle:catalogue-admin'])
    ->group(function () {
        Route::get('skill-categories', [CatalogueAdminController::class, 'categories'])->name('categories.index');
        Route::post('skill-categories', [CatalogueAdminController::class, 'storeCategory'])->name('categories.store');
        Route::patch('skill-categories/{skillCategory}', [CatalogueAdminController::class, 'updateCategory'])->name('categories.update');

        Route::get('skills', [CatalogueAdminController::class, 'skills'])->name('skills.index');
        Route::post('skills', [CatalogueAdminController::class, 'storeSkill'])->name('skills.store');
        Route::get('skills/{catalogueSkill}', [CatalogueAdminController::class, 'showSkill'])->name('skills.show');
        Route::patch('skills/{catalogueSkill}', [CatalogueAdminController::class, 'updateSkill'])->name('skills.update');
        Route::post('skills/{catalogueSkill}/aliases', [CatalogueAdminController::class, 'storeAlias'])->name('aliases.store');
        Route::delete('skills/{catalogueSkill}/aliases/{alias}', [CatalogueAdminController::class, 'destroyAlias'])->name('aliases.destroy');

        Route::get('catalogue-terms', [CatalogueAdminController::class, 'terms'])->name('terms.index');
        Route::post('catalogue-terms/{kind}/{action}', [CatalogueAdminController::class, 'decideTerm'])
            ->whereIn('kind', ['skill', 'language'])->whereIn('action', ['add', 'alias', 'dismiss', 'reopen'])->name('terms.decide');
    });

// Checkpoint 4.3: custom-entry moderation (M2_PLAN §1c, D-075 to D-078). Needs
// content.moderate (iaz_admin, super_admin only). No route here returns who uses
// a wording or any profile content.
Route::pattern('restriction', '[0-9a-fA-F-]{36}');
Route::pattern('redactionRequest', '[0-9a-fA-F-]{36}');
Route::prefix('admin/moderation')->name('api.v1.admin.moderation.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:content.moderate', 'throttle:moderation'])
    ->group(function () {
        Route::get('restrictions', [ModerationRestrictionController::class, 'index'])->name('restrictions.index');
        Route::post('restrictions', [ModerationRestrictionController::class, 'store'])->name('restrictions.store');
        Route::post('restrictions/{restriction}/correct-reason', [ModerationRestrictionController::class, 'correctReason'])->name('restrictions.correct');
        Route::post('restrictions/{restriction}/lift', [ModerationRestrictionController::class, 'lift'])->name('restrictions.lift');

        // P3: pseudonymous appeal queue and decisions. Deciding never lifts a restriction.
        // The global `appeal` and `notice` patterns are declared after this group, so
        // they do not apply here: each route constrains its id explicitly (malformed → 404).
        Route::get('appeals', [ModerationAppealController::class, 'index'])->name('appeals.index');
        Route::post('appeals/{appeal}/uphold', [ModerationAppealController::class, 'uphold'])->whereUuid('appeal')->name('appeals.uphold');
        Route::post('appeals/{appeal}/grant-exception', [ModerationAppealController::class, 'grantException'])->whereUuid('appeal')->name('appeals.grant');

        // P4a: identity reveal (one moderator, documented reason) and delayed owner notices.
        Route::post('appeals/{appeal}/reveal-identity', [ModerationIdentityController::class, 'reveal'])->whereUuid('appeal')->name('appeals.reveal');
        Route::get('identity-notices', [ModerationIdentityController::class, 'notices'])->name('identity-notices.index');
        Route::post('identity-notices/{notice}/renew', [ModerationIdentityController::class, 'renew'])->whereUuid('notice')->name('identity-notices.renew');
        Route::post('identity-notices/{notice}/release', [ModerationIdentityController::class, 'release'])->whereUuid('notice')->name('identity-notices.release');

        // P5: two-person redaction (D-081). Deciding also needs moderation.redaction.approve.
        Route::post('appeals/{appeal}/redaction-requests', [ModerationRedactionController::class, 'store'])->whereUuid('appeal')->name('redactions.store');
        Route::get('redaction-requests', [ModerationRedactionController::class, 'index'])->name('redactions.index');
        Route::post('redaction-requests/{redactionRequest}/cancel', [ModerationRedactionController::class, 'cancel'])->name('redactions.cancel');
        Route::middleware('can:moderation.redaction.approve')->group(function () {
            Route::post('redaction-requests/{redactionRequest}/approve', [ModerationRedactionController::class, 'approve'])->name('redactions.approve');
            Route::post('redaction-requests/{redactionRequest}/reject', [ModerationRedactionController::class, 'reject'])->name('redactions.reject');
        });
    });

// P3: the owner's own appeals (scoped to the signed-in user; others' entries and appeals are 404).
Route::pattern('appeal', '[0-9a-fA-F-]{36}');
Route::pattern('notice', '[0-9a-fA-F-]{36}');
Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.talent.')->group(function () {
    Route::get('me/moderation/appeals', [OwnerAppealController::class, 'index'])->name('appeals.index');
    Route::get('me/moderation/summary', [OwnerAppealController::class, 'summary'])->name('moderation.summary');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/talent/skills/{skill}/appeal', [OwnerAppealController::class, 'appealSkill'])->name('skills.appeal');
        Route::post('me/talent/languages/{language}/appeal', [OwnerAppealController::class, 'appealLanguage'])->name('languages.appeal');
        Route::post('me/moderation/appeals/{appeal}/withdraw', [OwnerAppealController::class, 'withdraw'])->name('appeals.withdraw');
        Route::post('me/moderation/notices/seen', [OwnerAppealController::class, 'markSeen'])->name('moderation.seen');
    });
});
