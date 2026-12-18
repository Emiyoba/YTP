<?php

use App\Modules\Learning\Http\Controllers\AdminAgreementLearningController as AdminAgreementLearning;
use App\Modules\Learning\Http\Controllers\AdminCategoryController as Categories;
use App\Modules\Learning\Http\Controllers\AdminCertificateController as AdminCertificates;
use App\Modules\Learning\Http\Controllers\AdminLearningDashboardController as AdminDashboard;
use App\Modules\Learning\Http\Controllers\AdminLearningModerationController as AdminModeration;
use App\Modules\Learning\Http\Controllers\AdminProviderController as AdminProviders;
use App\Modules\Learning\Http\Controllers\AdminReviewController as AdminReviews;
use App\Modules\Learning\Http\Controllers\AdminVideoHostController as VideoHosts;
use App\Modules\Learning\Http\Controllers\CatalogueController as Catalogue;
use App\Modules\Learning\Http\Controllers\CertificateController as Certificates;
use App\Modules\Learning\Http\Controllers\CohortController as Cohorts;
use App\Modules\Learning\Http\Controllers\CourseAuthoringController as Authoring;
use App\Modules\Learning\Http\Controllers\LearnerCohortController as LearnerCohorts;
use App\Modules\Learning\Http\Controllers\LearnerController as Learner;
use App\Modules\Learning\Http\Controllers\LearningSafetyController as Safety;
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
            // M8.9 (D-258): cohorts for learning managers (S1); counts-only reports for managers and reporters (S13).
            Route::get('cohorts', [Cohorts::class, 'index'])->name('cohorts.index');
            Route::get('reports', [Cohorts::class, 'reports'])->name('reports');
            Route::get('reports.csv', [Cohorts::class, 'reportsCsv'])->name('reports.csv');
            Route::post('cohorts', [Cohorts::class, 'store'])->middleware('throttle:learning-writes')->name('cohorts.store');
            Route::prefix('cohorts/{cohort}')->whereUuid('cohort')->name('cohorts.')->group(function () {
                Route::get('/', [Cohorts::class, 'show'])->name('show');
                Route::middleware('throttle:learning-writes')->group(function () {
                    Route::patch('/', [Cohorts::class, 'update'])->name('update');
                    Route::post('open', [Cohorts::class, 'open'])->name('open');
                    Route::post('close', [Cohorts::class, 'close'])->name('close');
                    Route::post('archive', [Cohorts::class, 'archive'])->name('archive');
                    Route::post('link', [Cohorts::class, 'link'])->name('link');
                    Route::post('invitations/{invitation}/cancel', [Cohorts::class, 'cancelInvitation'])->whereUuid('invitation')->name('invitations.cancel');
                });
                Route::post('invitations', [Cohorts::class, 'invite'])->middleware('throttle:cohort-invites')->name('invitations.store');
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
            // M8.3 (C5): the video host allow-list.
            Route::get('video-hosts', [VideoHosts::class, 'index'])->name('video-hosts.index');
            Route::post('video-hosts', [VideoHosts::class, 'store'])->name('video-hosts.store');
            Route::put('video-hosts/{host}', [VideoHosts::class, 'update'])->whereUuid('host')->name('video-hosts.update');
        });

    // M8.4 (D-233): course reviews, for Learning Reviewers only (Z2). Moves also check the conflict rule (V6).
    Route::prefix('admin/learning/reviews')->name('api.v1.admin.learning.reviews.')
        ->middleware(['can:workspace.admin.access', 'can:learning.review'])->group(function () {
            Route::get('/', [AdminReviews::class, 'index'])->name('index');
            Route::prefix('{version}')->whereUuid('version')->group(function () {
                Route::get('/', [AdminReviews::class, 'show'])->name('show');
                Route::post('files/{document}/link', [AdminReviews::class, 'fileLink'])->whereUuid('document')->name('files.link');
                Route::middleware('throttle:learning-writes')->group(function () {
                    Route::post('claim', [AdminReviews::class, 'claim'])->name('claim');
                    Route::post('release', [AdminReviews::class, 'release'])->name('release');
                    Route::post('take-over', [AdminReviews::class, 'takeOver'])->name('take-over');
                    Route::post('approve', [AdminReviews::class, 'approve'])->name('approve');
                    Route::post('request-changes', [AdminReviews::class, 'requestChanges'])->name('request-changes');
                    Route::post('reject', [AdminReviews::class, 'reject'])->name('reject');
                });
            });
        });

    /*
    | M8.3 course authoring (M8_3_PLAN §4.3, D-228). No route-level permission: authors are trainers and members
    | holding Learning manager, readers are owners and assigned instructors (CourseAuthors); everyone else 404.
    */
    Route::prefix('learning/authoring')->name('api.v1.learning.authoring.')->group(function () {
        Route::get('options', [Authoring::class, 'options'])->name('options');
        Route::get('courses', [Authoring::class, 'index'])->name('courses.index');
        Route::prefix('courses/{course}')->whereUuid('course')->name('courses.')->group(function () {
            Route::get('/', [Authoring::class, 'show'])->name('show');
            Route::get('preview', [Authoring::class, 'preview'])->name('preview');
            // M8.4: readiness and history.
            Route::get('readiness', [Authoring::class, 'readiness'])->name('readiness');
            Route::get('history', [Authoring::class, 'history'])->name('history');
            // M8.6 (A11): first names and progress, for authors and assigned instructors.
            Route::get('learners', [Authoring::class, 'learners'])->name('learners');
            Route::post('files/{document}/link', [Authoring::class, 'fileLink'])->whereUuid('document')->name('files.link');
        });
        Route::middleware('throttle:learning-writes')->group(function () {
            Route::post('courses', [Authoring::class, 'store'])->name('courses.store');
            Route::prefix('courses/{course}')->whereUuid('course')->name('courses.')->group(function () {
                Route::put('draft', [Authoring::class, 'update'])->name('update');
                Route::put('rights', [Authoring::class, 'rights'])->name('rights');
                Route::delete('/', [Authoring::class, 'destroy'])->name('destroy');
                Route::post('modules', [Authoring::class, 'addModule'])->name('modules.store');
                Route::put('modules/{module}', [Authoring::class, 'updateModule'])->whereUuid('module')->name('modules.update');
                Route::delete('modules/{module}', [Authoring::class, 'removeModule'])->whereUuid('module')->name('modules.destroy');
                Route::post('modules/{module}/lessons', [Authoring::class, 'addLesson'])->whereUuid('module')->name('lessons.store');
                Route::put('lessons/{lesson}', [Authoring::class, 'updateLesson'])->whereUuid('lesson')->name('lessons.update');
                Route::delete('lessons/{lesson}', [Authoring::class, 'removeLesson'])->whereUuid('lesson')->name('lessons.destroy');
                Route::post('lessons/{lesson}/items', [Authoring::class, 'addItem'])->whereUuid('lesson')->name('items.store');
                Route::put('items/{item}', [Authoring::class, 'updateItem'])->whereUuid('item')->name('items.update');
                Route::delete('items/{item}', [Authoring::class, 'removeItem'])->whereUuid('item')->name('items.destroy');
                Route::put('order', [Authoring::class, 'order'])->name('order');
                // M8.7: quiz questions, each saved with its options.
                Route::post('items/{item}/questions', [Authoring::class, 'addQuestion'])->whereUuid('item')->name('questions.store');
                Route::put('items/{item}/questions/order', [Authoring::class, 'orderQuestions'])->whereUuid('item')->name('questions.order');
                Route::put('questions/{question}', [Authoring::class, 'updateQuestion'])->whereUuid('question')->name('questions.update');
                Route::delete('questions/{question}', [Authoring::class, 'removeQuestion'])->whereUuid('question')->name('questions.destroy');
                Route::post('files', [Authoring::class, 'upload'])->middleware('throttle:documents-upload')->name('files.store');
                Route::put('image', [Authoring::class, 'image'])->name('image');
                Route::put('instructors', [Authoring::class, 'setInstructors'])->name('instructors.set');
                Route::put('instructors/me', [Authoring::class, 'showMyName'])->name('instructors.me');
                // M8.4 (D-233): review and publishing.
                Route::post('submit', [Authoring::class, 'submit'])->name('submit');
                Route::post('withdraw', [Authoring::class, 'withdraw'])->name('withdraw');
                Route::post('versions', [Authoring::class, 'startVersion'])->name('versions.store');
                Route::post('unpublish', [Authoring::class, 'unpublish'])->name('unpublish');
                Route::post('republish', [Authoring::class, 'republish'])->name('republish');
            });
        });
    });

    // M8.6 (D-243): taking courses. Any signed-in account may learn (R1); each enrolment is its learner's alone.
    Route::name('api.v1.learning.')->group(function () {
        Route::get('learning/courses/{slug}/enrolment', [Learner::class, 'forCourse'])->where('slug', '[a-z0-9-]{1,140}')->name('course.enrolment');
        Route::post('learning/courses/{slug}/enrol', [Learner::class, 'enrol'])->where('slug', '[a-z0-9-]{1,140}')->middleware('throttle:learning-writes')->name('course.enrol');
        Route::get('learning/enrolments', [Learner::class, 'index'])->name('enrolments.index');
        Route::prefix('learning/enrolments/{enrolment}')->whereUuid('enrolment')->name('enrolments.')->group(function () {
            Route::get('/', [Learner::class, 'show'])->name('show');
            Route::post('withdraw', [Learner::class, 'withdraw'])->middleware('throttle:learning-writes')->name('withdraw');
            Route::prefix('items/{item}')->whereUuid('item')->group(function () {
                Route::post('complete', [Learner::class, 'complete'])->middleware('throttle:learning-progress')->name('complete');
                Route::delete('complete', [Learner::class, 'undo'])->middleware('throttle:learning-progress')->name('undo');
                Route::post('file-link', [Learner::class, 'fileLink'])->name('file-link');
                // M8.7: start a quiz attempt, or return the open one.
                Route::post('attempts', [Learner::class, 'startQuiz'])->middleware('throttle:learning-writes')->name('attempts.start');
            });
            Route::prefix('attempts/{attempt}')->whereUuid('attempt')->name('attempts.')->group(function () {
                Route::get('/', [Learner::class, 'attempt'])->name('show');
                Route::put('answers/{question}', [Learner::class, 'answer'])->whereUuid('question')->middleware('throttle:learning-progress')->name('answer');
                Route::post('submit', [Learner::class, 'submit'])->middleware('throttle:learning-progress')->name('submit');
            });
        });
    });

    // M8.8 (D-253): the holder's certificates (L1, L7, L8, L11). Anyone else gets 404.
    Route::name('api.v1.learning.certificates.')->group(function () {
        Route::post('learning/enrolments/{enrolment}/certificate', [Certificates::class, 'issue'])->whereUuid('enrolment')->middleware('throttle:learning-writes')->name('issue');
        Route::get('learning/certificates', [Certificates::class, 'index'])->name('index');
        Route::prefix('learning/certificates/{certificate}')->whereUuid('certificate')->group(function () {
            Route::get('/', [Certificates::class, 'show'])->name('show');
            Route::get('pdf', [Certificates::class, 'pdf'])->middleware('throttle:learning-writes')->name('pdf');
            Route::post('profile', [Certificates::class, 'profile'])->middleware('throttle:learning-writes')->name('profile');
            Route::post('appeal', [Certificates::class, 'appeal'])->middleware('throttle:learning-writes')->name('appeal');
        });
    });

    // M8.9 (D-258): a learner's cohort invitations (S4), the cohort link (S5) and their cohorts (S7).
    Route::name('api.v1.learning.cohorts.')->group(function () {
        Route::get('learning/invitations', [LearnerCohorts::class, 'invitations'])->name('invitations');
        Route::post('learning/invitations/{invitation}/accept', [LearnerCohorts::class, 'accept'])->whereUuid('invitation')->middleware('throttle:learning-writes')->name('accept');
        Route::post('learning/invitations/{invitation}/decline', [LearnerCohorts::class, 'decline'])->whereUuid('invitation')->middleware('throttle:learning-writes')->name('decline');
        Route::get('learning/cohorts', [LearnerCohorts::class, 'index'])->name('index');
        Route::post('learning/cohorts/{cohort}/leave', [LearnerCohorts::class, 'leave'])->whereUuid('cohort')->middleware('throttle:learning-writes')->name('leave');
        Route::get('learning/cohorts/join/{code}', [LearnerCohorts::class, 'showLink'])->where('code', '[A-Za-z0-9]{1,40}')->middleware('throttle:cohort-join')->name('link');
        Route::post('learning/cohorts/join/{code}', [LearnerCohorts::class, 'joinLink'])->where('code', '[A-Za-z0-9]{1,40}')->middleware('throttle:cohort-join')->name('join');
    });

    // M8.9 (S13, X27): an agreement's sponsored cohorts, counts only, for finance staff.
    Route::prefix('admin/entitlements/agreements/{agreement}/learning')->name('api.v1.admin.agreements.learning.')->whereUuid('agreement')
        ->middleware(['can:workspace.admin.access', 'can:entitlements.view'])->group(function () {
            Route::get('/', [AdminAgreementLearning::class, 'show'])->name('show');
            Route::get('csv', [AdminAgreementLearning::class, 'csv'])->name('csv');
        });

    // M8.8 (L10, L11): revoke, reissue and appeals.
    Route::prefix('admin/learning/certificates')->name('api.v1.admin.learning.certificates.')
        ->middleware(['can:workspace.admin.access', 'can:learning.certificates.manage'])->group(function () {
            Route::get('/', [AdminCertificates::class, 'index'])->name('index');
            Route::get('appeals', [AdminCertificates::class, 'appeals'])->name('appeals');
            Route::prefix('{certificate}')->whereUuid('certificate')->group(function () {
                Route::get('/', [AdminCertificates::class, 'show'])->name('show');
                Route::middleware('throttle:learning-writes')->group(function () {
                    Route::post('revoke', [AdminCertificates::class, 'revoke'])->name('revoke');
                    Route::post('reissue', [AdminCertificates::class, 'reissue'])->name('reissue');
                    Route::post('appeal', [AdminCertificates::class, 'decide'])->name('decide');
                });
            });
        });

    // M8.10 (D-262): reports (N6, N7), the moderation notices and appeals of the providers a person speaks for (N11),
    // and "Emails about learning" (N2). The list itself is `me/notifications?workspace=learning` (N1).
    Route::name('api.v1.learning.safety.')->group(function () {
        Route::post('learning/reports', [Safety::class, 'report'])->middleware('throttle:learning-reports')->name('reports.store');
        Route::get('learning/moderation', [Safety::class, 'notices'])->name('moderation.index');
        Route::post('learning/moderation/{action}/appeal', [Safety::class, 'appeal'])->whereUuid('action')->middleware('throttle:learning-reports')->name('moderation.appeal');
        Route::get('learning/notice-preferences', [Safety::class, 'preferences'])->name('notice-preferences.show');
        Route::put('learning/notice-preferences', [Safety::class, 'updatePreferences'])->middleware('throttle:learning-writes')->name('notice-preferences.update');
    });

    // M8.10 (N8 to N12): staff moderation.
    Route::prefix('admin/learning/moderation')->name('api.v1.admin.learning.moderation.')
        ->middleware(['can:workspace.admin.access', 'can:learning.moderate'])->group(function () {
            Route::get('reports', [AdminModeration::class, 'queue'])->name('queue');
            Route::get('lists', [AdminModeration::class, 'lists'])->name('lists');
            Route::get('reports/{report}', [AdminModeration::class, 'show'])->whereUuid('report')->name('show');
            Route::post('reports/{report}/file-link', [AdminModeration::class, 'fileLink'])->whereUuid('report')->name('file-link');
            Route::middleware('throttle:learning-writes')->group(function () {
                Route::post('actions', [AdminModeration::class, 'act'])->name('act');
                Route::post('reports/{report}/dismiss', [AdminModeration::class, 'dismiss'])->whereUuid('report')->name('dismiss');
                Route::post('appeals/{appeal}/decide', [AdminModeration::class, 'decide'])->whereUuid('appeal')->name('decide');
            });
        });

    // M8.10 (N13): the staff dashboard, counts only.
    Route::get('admin/learning/dashboard', [AdminDashboard::class, 'show'])->middleware(['can:workspace.admin.access', 'can:learning.monitor'])
        ->name('api.v1.admin.learning.dashboard');

    // The file itself: a signed, 5-minute link that also needs the reader's session (M8.3).
    Route::get('learning/files/{document}/content', [Authoring::class, 'content'])->whereUuid('document')->middleware('signed')->name('api.v1.learning.files.content');
});

// M8.5 (D-238): the public Learning Centre, without signing in (X2). Only published courses of approved providers.
Route::prefix('public/learning')->name('api.v1.public.learning.')->middleware('throttle:public-learning')->group(function () {
    Route::get('courses', [Catalogue::class, 'index'])->name('courses');
    Route::get('courses/{slug}', [Catalogue::class, 'show'])->where('slug', '[a-z0-9-]{1,140}')->name('course');
    Route::get('categories', [Catalogue::class, 'categories'])->name('categories');
    Route::get('sitemap-entries', [Catalogue::class, 'sitemap'])->name('sitemap');
});
Route::get('public/learning/courses/{slug}/image', [Catalogue::class, 'image'])->where('slug', '[a-z0-9-]{1,140}')
    ->middleware('throttle:public-images')->name('api.v1.public.learning.image');

// M8.8 (L6): public verification by reference, 30 a minute per IP (design §9).
Route::get('public/certificates/{reference}', [Certificates::class, 'verify'])->where('reference', '[A-Za-z0-9 -]{1,40}')
    ->middleware('throttle:certificate-verify')->name('api.v1.public.certificates.verify');
