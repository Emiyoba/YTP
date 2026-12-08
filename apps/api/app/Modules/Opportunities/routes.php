<?php

use App\Modules\Opportunities\Http\Controllers\ApplicationController;
use App\Modules\Opportunities\Http\Controllers\ApplicationReviewController;
use App\Modules\Opportunities\Http\Controllers\EmployerNoticeController;
use App\Modules\Opportunities\Http\Controllers\InterviewController;
use App\Modules\Opportunities\Http\Controllers\InvitationController;
use App\Modules\Opportunities\Http\Controllers\JobAlertController;
use App\Modules\Opportunities\Http\Controllers\ModerationController;
use App\Modules\Opportunities\Http\Controllers\NotificationController;
use App\Modules\Opportunities\Http\Controllers\OpportunityController;
use App\Modules\Opportunities\Http\Controllers\OrganisationController;
use App\Modules\Opportunities\Http\Controllers\OrganisationReviewController;
use App\Modules\Opportunities\Http\Controllers\PostingController;
use App\Modules\Opportunities\Http\Controllers\RecommendationController;
use App\Modules\Opportunities\Http\Controllers\TalentDiscoveryController;
use App\Modules\Opportunities\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| M3 Jobs and Internships (D-102), under /api/v1 (included from routes/api.php).
| M3.1: employer organisations and membership. Non-members get 404; owner-only actions give 403 to
| recruiters. Access to the Employer workspace needs the approved Employer role (D-030).
*/

Route::pattern('organisation', '[0-9a-fA-F-]{36}');
Route::pattern('member', '[0-9a-fA-F-]{36}');
Route::pattern('invitation', '[0-9a-fA-F-]{36}');
Route::pattern('evidence', '[0-9a-fA-F-]{36}');
Route::pattern('posting', '[0-9a-fA-F-]{36}');

Route::prefix('employer')->name('api.v1.employer.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->group(function () {
        Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
        Route::get('organisations/{organisation}', [OrganisationController::class, 'show'])->name('organisations.show');
        Route::get('organisations/{organisation}/members', [OrganisationController::class, 'members'])->name('organisations.members');
        // M3.2 verification: every member sees the status; owners manage evidence, submit and withdraw.
        Route::get('organisations/{organisation}/verification', [VerificationController::class, 'show'])->name('organisations.verification');
        // M3.3 postings: every member sees them; owners manage all, recruiters the ones they created.
        Route::get('organisations/{organisation}/postings', [PostingController::class, 'index'])->name('postings.index');
        Route::get('organisations/{organisation}/postings/{posting}', [PostingController::class, 'show'])->name('postings.show');
        Route::middleware('throttle:employer-writes')->group(function () {
            Route::post('organisations', [OrganisationController::class, 'store'])->name('organisations.store');
            Route::patch('organisations/{organisation}', [OrganisationController::class, 'update'])->name('organisations.update');
            Route::delete('organisations/{organisation}', [OrganisationController::class, 'destroy'])->name('organisations.destroy');
            Route::post('organisations/{organisation}/logo', [OrganisationController::class, 'uploadLogo'])->middleware('throttle:documents-upload')->name('organisations.logo.store');
            Route::delete('organisations/{organisation}/logo', [OrganisationController::class, 'removeLogo'])->name('organisations.logo.destroy');
            Route::post('organisations/{organisation}/invitations', [OrganisationController::class, 'invite'])->middleware('throttle:employer-invitations')->name('organisations.invite');
            Route::delete('organisations/{organisation}/invitations/{invitation}', [OrganisationController::class, 'revokeInvitation'])->name('organisations.invitations.revoke');
            Route::patch('organisations/{organisation}/members/{member}', [OrganisationController::class, 'changeRole'])->name('organisations.members.role');
            Route::delete('organisations/{organisation}/members/{member}', [OrganisationController::class, 'removeMember'])->name('organisations.members.remove');
            Route::post('organisations/{organisation}/verification/evidence', [VerificationController::class, 'addEvidence'])->middleware('throttle:documents-upload')->name('organisations.evidence.store');
            Route::delete('organisations/{organisation}/verification/evidence/{evidence}', [VerificationController::class, 'removeEvidence'])->name('organisations.evidence.destroy');
            Route::post('organisations/{organisation}/verification/evidence/{evidence}/download', [VerificationController::class, 'downloadEvidence'])->name('organisations.evidence.download');
            Route::post('organisations/{organisation}/verification', [VerificationController::class, 'submit'])->name('organisations.verification.submit');
            Route::delete('organisations/{organisation}/verification', [VerificationController::class, 'withdraw'])->name('organisations.verification.withdraw');
            Route::post('organisations/{organisation}/postings', [PostingController::class, 'store'])->name('postings.store');
            Route::patch('organisations/{organisation}/postings/{posting}', [PostingController::class, 'update'])->name('postings.update');
            Route::delete('organisations/{organisation}/postings/{posting}', [PostingController::class, 'destroy'])->name('postings.destroy');
            Route::post('organisations/{organisation}/postings/{posting}/publish', [PostingController::class, 'publish'])->name('postings.publish');
            Route::post('organisations/{organisation}/postings/{posting}/close', [PostingController::class, 'close'])->name('postings.close');
            Route::post('organisations/{organisation}/postings/{posting}/archive', [PostingController::class, 'archive'])->name('postings.archive');
            // M3.9.2 (D-128): copy, extend and reopen.
            Route::post('organisations/{organisation}/postings/{posting}/copy', [PostingController::class, 'copy'])->name('postings.copy');
            Route::post('organisations/{organisation}/postings/{posting}/extend', [PostingController::class, 'extend'])->name('postings.extend');
            Route::post('organisations/{organisation}/postings/{posting}/reopen', [PostingController::class, 'reopen'])->name('postings.reopen');
        });
    });

// M3.2: the verification queue for staff with `organisations.verify` (no registry access).
Route::prefix('admin/organisations')->name('api.v1.admin.organisations.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:organisations.verify', 'throttle:organisation-review'])
    ->group(function () {
        Route::get('/', [OrganisationReviewController::class, 'index'])->name('index');
        Route::get('{organisation}', [OrganisationReviewController::class, 'show'])->name('show');
        Route::post('{organisation}/evidence/{evidence}/access', [OrganisationReviewController::class, 'evidence'])->middleware('throttle:organisation-evidence')->name('evidence');
        Route::post('{organisation}/verification/decision', [OrganisationReviewController::class, 'decide'])->name('decide');
    });

// M3.2: an evidence file, through a signed 5-minute link bound to the viewer's session (owners and reviewers).
Route::get('organisation-evidence/{evidence}/content', [VerificationController::class, 'content'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'signed', 'throttle:organisation-evidence'])->name('api.v1.organisation-evidence.content');

// Invitations addressed to the signed-in person (they may not have the Employer role yet).
Route::middleware(['auth:sanctum', 'active', 'verified'])->name('api.v1.')->group(function () {
    Route::get('me/organisation-invitations', [InvitationController::class, 'index'])->name('me.invitations');
    Route::middleware('throttle:employer-writes')->group(function () {
        Route::post('me/organisation-invitations/{invitation}/accept', [InvitationController::class, 'accept'])->name('me.invitations.accept');
        Route::post('me/organisation-invitations/{invitation}/decline', [InvitationController::class, 'decline'])->name('me.invitations.decline');
    });
});

// Public: an organisation's clean logo (image only).
Route::get('organisations/{organisation}/logo', [OrganisationController::class, 'logo'])->middleware('throttle:public-images')->name('api.v1.organisations.logo');

// M3.4 (D-106): public browsing without signing in (D-102 item D4). Never touches young people's profiles.
Route::middleware('throttle:public-opportunities')->name('api.v1.opportunities.')->group(function () {
    Route::get('opportunities', [OpportunityController::class, 'index'])->name('index');
    // M3.9.4 (D-128): the entries of the public sitemap (ids and dates only).
    Route::get('sitemap-entries', [OpportunityController::class, 'sitemap'])->name('sitemap');
    Route::get('opportunities/{posting}', [OpportunityController::class, 'show'])->name('show');
    Route::get('organisations/{organisation}', [OpportunityController::class, 'organisation'])->name('organisation');
});

// M3.4: a young person's saved opportunities (private to them).
Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.me.saved.')->group(function () {
    Route::get('me/saved-opportunities', [OpportunityController::class, 'saved'])->name('index');
    Route::get('me/saved-opportunities/ids', [OpportunityController::class, 'savedIds'])->name('ids');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::put('me/saved-opportunities/{posting}', [OpportunityController::class, 'save'])->name('store');
        Route::delete('me/saved-opportunities/{posting}', [OpportunityController::class, 'unsave'])->name('destroy');
    });
});

Route::pattern('application', '[0-9a-fA-F-]{36}');
Route::pattern('interview', '[0-9a-fA-F-]{36}');

// M3.5 (D-107): a young person's applications.
Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.me.applications.')->group(function () {
    Route::get('me/applications', [ApplicationController::class, 'index'])->name('index');
    Route::get('me/applications/options', [ApplicationController::class, 'options'])->name('options');
    Route::get('me/applications/{application}', [ApplicationController::class, 'show'])->name('show');
    Route::post('me/applications/preview', [ApplicationController::class, 'preview'])->middleware('throttle:talent-profile')->name('preview');
    Route::post('me/applications', [ApplicationController::class, 'store'])->middleware('throttle:applications')->name('store');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/applications/{application}/withdraw', [ApplicationController::class, 'withdraw'])->name('withdraw');
        Route::delete('me/applications/{application}', [ApplicationController::class, 'destroy'])->name('destroy');
        Route::post('me/applications/{application}/files', [ApplicationController::class, 'file'])->name('file');
        Route::post('me/applications/{application}/interviews/{interview}/answer', [InterviewController::class, 'respond'])->name('interviews.answer');
    });
});

// M3.5: a posting's applications for the organisation (owners: all postings; recruiters: their own).
Route::prefix('employer/organisations/{organisation}/postings/{posting}/applications')->name('api.v1.employer.applications.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->group(function () {
        Route::get('/', [ApplicationReviewController::class, 'index'])->name('index');
        Route::get('{application}', [ApplicationReviewController::class, 'show'])->name('show');
        Route::middleware('throttle:employer-writes')->group(function () {
            Route::post('{application}/status', [ApplicationReviewController::class, 'move'])->name('status');
            Route::post('{application}/notes', [ApplicationReviewController::class, 'note'])->name('notes');
            Route::post('{application}/files', [ApplicationReviewController::class, 'file'])->middleware('throttle:organisation-evidence')->name('file');
            // M3.9.3 (D-128): interviews for shortlisted applications.
            Route::post('{application}/interviews', [InterviewController::class, 'propose'])->name('interviews.propose');
            Route::post('{application}/interviews/{interview}/cancel', [InterviewController::class, 'cancel'])->name('interviews.cancel');
        });
    });

// M3.5: an application's CV or document, through a signed 5-minute link bound to the viewer's session.
Route::get('application-files/{application}/content', [ApplicationController::class, 'content'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'signed', 'throttle:organisation-evidence'])->name('api.v1.application-files.content');

// M3.6 (D-110): reporting and moderation.
Route::pattern('moderationAction', '[0-9a-fA-F-]{36}');
Route::post('opportunity-reports', [ModerationController::class, 'report'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'throttle:opportunity-reports'])->name('api.v1.opportunity-reports.store');

Route::prefix('admin/opportunity-moderation')->name('api.v1.admin.opportunity-moderation.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:opportunities.moderate', 'throttle:organisation-review'])
    ->group(function () {
        Route::get('reports', [ModerationController::class, 'queue'])->name('queue');
        Route::get('target', [ModerationController::class, 'target'])->name('target');
        Route::post('actions', [ModerationController::class, 'act'])->name('act');
        Route::post('dismiss', [ModerationController::class, 'dismiss'])->name('dismiss');
        Route::get('appeals', [ModerationController::class, 'appeals'])->name('appeals');
        Route::post('appeals/{appeal}/decide', [ModerationController::class, 'decideAppeal'])->whereUuid('appeal')->name('appeals.decide');
    });

Route::prefix('employer/organisations/{organisation}/moderation')->name('api.v1.employer.moderation.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->group(function () {
        Route::get('/', [ModerationController::class, 'notices'])->name('index');
        Route::post('{moderationAction}/appeal', [ModerationController::class, 'appeal'])->middleware('throttle:employer-writes')->name('appeal');
    });

// M3.7 (D-112): employer talent discovery, consented profiles only. Members of a verified organisation
// that is not suspended search, open profiles (POST: each opening is recorded) and invite.
Route::pattern('talentProfile', '[0-9a-fA-F-]{36}');
Route::pattern('talentInvitation', '[0-9a-fA-F-]{36}');
// M3.10.1 (D-134): how each member hears about new applications (straight away or one summary a day).
Route::prefix('employer/organisations/{organisation}/notice-preference')->name('api.v1.employer.notice-preference.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->group(function () {
        Route::get('/', [EmployerNoticeController::class, 'show'])->name('show');
        Route::put('/', [EmployerNoticeController::class, 'update'])->middleware('throttle:employer-writes')->name('update');
    });

Route::prefix('employer/organisations/{organisation}/talent')->name('api.v1.employer.talent.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->group(function () {
        Route::get('/', [TalentDiscoveryController::class, 'search'])->middleware('throttle:talent-search')->name('search');
        Route::post('{talentProfile}/open', [TalentDiscoveryController::class, 'open'])->middleware('throttle:talent-search')->name('open');
        Route::post('{talentProfile}/invitations', [TalentDiscoveryController::class, 'invite'])->middleware('throttle:employer-writes')->name('invite');
    });

// M3.7: a young person's invitations to apply, and the organisations that opened their profile.
Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.me.')->group(function () {
    Route::get('me/talent-invitations', [TalentDiscoveryController::class, 'invitations'])->name('talent-invitations.index');
    Route::post('me/talent-invitations/{talentInvitation}/decline', [TalentDiscoveryController::class, 'decline'])
        ->middleware('throttle:talent-profile')->name('talent-invitations.decline');
    Route::post('me/talent-invitations/{talentInvitation}/report', [TalentDiscoveryController::class, 'report'])
        ->middleware('throttle:opportunity-reports')->name('talent-invitations.report');
    Route::get('me/profile-views', [TalentDiscoveryController::class, 'views'])->name('profile-views');
});

// M3.9.1 (D-128): a young person's saved searches and job alerts.
Route::pattern('savedSearch', '[0-9a-fA-F-]{36}');
Route::middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage'])->name('api.v1.me.saved-searches.')->group(function () {
    Route::get('me/saved-searches', [JobAlertController::class, 'index'])->name('index');
    Route::middleware('throttle:talent-profile')->group(function () {
        Route::post('me/saved-searches', [JobAlertController::class, 'store'])->name('store');
        Route::patch('me/saved-searches/{savedSearch}', [JobAlertController::class, 'update'])->name('update');
        Route::delete('me/saved-searches/{savedSearch}', [JobAlertController::class, 'destroy'])->name('destroy');
        Route::put('me/job-alerts/email', [JobAlertController::class, 'email'])->name('email');
        Route::put('me/job-alerts/preferences', [JobAlertController::class, 'preferences'])->name('preferences');
    });
});

// M3.10.3 (D-134): opportunities recommended from the young person's own Talent Profile (seen only by them).
Route::get('me/recommendations', [RecommendationController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:talent.profile.manage', 'throttle:talent-profile'])->name('api.v1.me.recommendations');

// M3.9.1: the one-click unsubscribe link in job alert emails (no sign-in; by token).
Route::post('job-alerts/unsubscribe', [JobAlertController::class, 'unsubscribe'])
    ->middleware('throttle:public-opportunities')->name('api.v1.job-alerts.unsubscribe');

// M3.8 (D-113): the signed-in person's own notifications, one list per workspace.
Route::middleware(['auth:sanctum', 'active', 'verified'])->name('api.v1.me.notifications.')->group(function () {
    Route::get('me/notifications', [NotificationController::class, 'index'])->middleware('throttle:notifications')->name('index');
    // M3.10.4: the unread counts for the header (refreshed every 60 seconds).
    // Blocks with logout (see Identity routes): polled by the header, it must not outlive a logout.
    Route::get('me/notifications/unread', [NotificationController::class, 'unread'])->middleware('throttle:notifications-count')->block(5, 5)->name('unread');
    Route::middleware('throttle:notifications')->group(function () {
        Route::post('me/notifications/read-all', [NotificationController::class, 'readAll'])->name('read-all');
        Route::post('me/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('read');
    });
});
