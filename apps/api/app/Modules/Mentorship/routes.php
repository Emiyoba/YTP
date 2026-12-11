<?php

use App\Modules\Mentorship\Http\Controllers\MenteeRequestController as MenteeRequests;
use App\Modules\Mentorship\Http\Controllers\MentorAffiliationController as MentorAffiliations;
use App\Modules\Mentorship\Http\Controllers\MentorProfileController as Profile;
use App\Modules\Mentorship\Http\Controllers\MentorRequestController as MentorRequests;
use App\Modules\Mentorship\Http\Controllers\MentorshipAccountController as Account;
use App\Modules\Mentorship\Http\Controllers\MentorshipBlockController as Blocks;
use App\Modules\Mentorship\Http\Controllers\MentorshipDiscoveryController as Discovery;
use App\Modules\Mentorship\Http\Controllers\MentorTopicController as Topics;
use App\Modules\Mentorship\Http\Controllers\OrganisationMentorshipController as OrgMentorship;
use Illuminate\Support\Facades\Route;

/*
| M7 Mentorship (M7_PLAN, M7_1_DESIGN, D-145, D-146). M7.2: mentor profiles, the account time zone and the
| adult declaration. A mentor's own profile needs `mentorship.mentor` (the Mentor role, D-030); the topics
| catalogue is maintained by staff with `mentorship.settings.manage`. Open discovery comes in M7.4.
*/

Route::middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('me/time-zone', [Account::class, 'timeZone'])->name('api.v1.me.time-zone');
    Route::put('me/time-zone', [Account::class, 'updateTimeZone'])->middleware('throttle:mentorship-writes')->name('api.v1.me.time-zone.update');

    Route::prefix('mentorship')->name('api.v1.mentorship.')->group(function () {
        Route::post('adult-declaration', [Account::class, 'declareAdult'])->middleware('throttle:mentorship-writes')->name('adult-declaration');
        Route::get('topics', [Topics::class, 'index'])->name('topics');

        Route::middleware('can:mentorship.mentor')->prefix('mentor-profile')->name('profile.')->group(function () {
            Route::get('/', [Profile::class, 'show'])->name('show');
            Route::get('preview', [Profile::class, 'preview'])->name('preview');
            Route::middleware('throttle:mentorship-writes')->group(function () {
                Route::put('/', [Profile::class, 'save'])->name('save');
                Route::post('publish', [Profile::class, 'publish'])->name('publish');
                Route::post('pause', [Profile::class, 'pause'])->name('pause');
                Route::post('archive', [Profile::class, 'archive'])->name('archive');
            });
        });
    });

    Route::prefix('admin/mentorship/topics')->name('api.v1.admin.mentorship.topics.')
        ->middleware(['can:workspace.admin.access', 'can:mentorship.settings.manage'])->group(function () {
            Route::get('/', [Topics::class, 'adminIndex'])->name('index');
            Route::post('/', [Topics::class, 'store'])->name('store');
            Route::patch('{topic}', [Topics::class, 'update'])->whereUuid('topic')->name('update');
        });
});

/*
| M7.3 (M7_3_PLAN, D-151): organisational participation. The organisation side is in the Employer workspace
| (members still need the Employer role, H4); each action checks the member's mentorship key. The mentor
| side needs `mentorship.mentor`; affiliated mentors never become members (J1).
*/
Route::prefix('employer/organisations/{organisation}/mentorship')->name('api.v1.employer.mentorship.')
    ->whereUuid('organisation')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])->group(function () {
        Route::get('/', [OrgMentorship::class, 'show'])->name('show');
        Route::get('permissions', [OrgMentorship::class, 'permissions'])->name('permissions');
        Route::get('profile/preview', [OrgMentorship::class, 'preview'])->name('profile.preview');
        Route::get('affiliations', [OrgMentorship::class, 'affiliations'])->name('affiliations');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::put('mode', [OrgMentorship::class, 'mode'])->name('mode');
            Route::put('permissions/{member}', [OrgMentorship::class, 'setPermissions'])->whereUuid('member')->name('permissions.set');
            Route::put('profile', [OrgMentorship::class, 'saveProfile'])->name('profile.save');
            Route::post('profile/publish', [OrgMentorship::class, 'publish'])->name('profile.publish');
            Route::post('profile/unpublish', [OrgMentorship::class, 'unpublish'])->name('profile.unpublish');
            Route::post('affiliations', [OrgMentorship::class, 'invite'])->name('affiliations.invite');
            Route::post('affiliations/{affiliation}/revoke', [OrgMentorship::class, 'revoke'])->whereUuid('affiliation')->name('affiliations.revoke');
            Route::post('affiliations/{affiliation}/end', [OrgMentorship::class, 'end'])->whereUuid('affiliation')->name('affiliations.end');
        });
    });

Route::prefix('mentorship/affiliations')->name('api.v1.mentorship.affiliations.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:mentorship.mentor'])->group(function () {
        Route::get('/', [MentorAffiliations::class, 'index'])->name('index');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('{affiliation}/accept', [MentorAffiliations::class, 'accept'])->whereUuid('affiliation')->name('accept');
            Route::post('{affiliation}/decline', [MentorAffiliations::class, 'decline'])->whereUuid('affiliation')->name('decline');
            Route::post('{affiliation}/leave', [MentorAffiliations::class, 'leave'])->whereUuid('affiliation')->name('leave');
            Route::put('{affiliation}/show', [MentorAffiliations::class, 'show'])->whereUuid('affiliation')->name('show');
        });
    });

/*
| M7.4 (M7_4_PLAN, D-156): discovery and requests. Discovery and requests need the adult declaration (K6,
| checked in the services). Mentors answer requests with `mentorship.mentor`; coordinators answer requests
| to their organisation in the M7.3 route group below.
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('mentors', [Discovery::class, 'mentors'])->name('mentors.index');
    Route::get('mentors/{profile}', [Discovery::class, 'mentor'])->whereUuid('profile')->name('mentors.show');
    Route::get('organisations', [Discovery::class, 'organisations'])->name('organisations.index');
    Route::get('organisations/{organisation}', [Discovery::class, 'organisation'])->whereUuid('organisation')->name('organisations.show');

    Route::get('requests', [MenteeRequests::class, 'index'])->name('requests.index');
    Route::get('mentorships', [MenteeRequests::class, 'mentorships'])->name('mentorships.index');
    Route::get('profile-views', [MenteeRequests::class, 'profileViews'])->name('profile-views');
    Route::get('blocks', [Blocks::class, 'index'])->name('blocks.index');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('requests', [MenteeRequests::class, 'store'])->name('requests.store');
        Route::post('requests/{mentorshipRequest}/withdraw', [MenteeRequests::class, 'withdraw'])->whereUuid('mentorshipRequest')->name('requests.withdraw');
        Route::post('mentorships/{mentorship}/end', [MenteeRequests::class, 'end'])->whereUuid('mentorship')->name('mentorships.end');
        Route::post('blocks', [Blocks::class, 'store'])->name('blocks.store');
        Route::delete('blocks/{block}', [Blocks::class, 'destroy'])->whereUuid('block')->name('blocks.destroy');
    });

    Route::middleware('can:mentorship.mentor')->prefix('requests')->name('requests.')->group(function () {
        Route::get('received', [MentorRequests::class, 'received'])->name('received');
        Route::get('{mentorshipRequest}', [MentorRequests::class, 'show'])->whereUuid('mentorshipRequest')->name('show');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('{mentorshipRequest}/accept', [MentorRequests::class, 'accept'])->whereUuid('mentorshipRequest')->name('accept');
            Route::post('{mentorshipRequest}/decline', [MentorRequests::class, 'decline'])->whereUuid('mentorshipRequest')->name('decline');
        });
    });
});

Route::prefix('employer/organisations/{organisation}/mentorship/requests')->name('api.v1.employer.mentorship.requests.')
    ->whereUuid('organisation')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])->group(function () {
        Route::get('/', [OrgMentorship::class, 'requests'])->name('index');
        Route::get('{mentorshipRequest}', [OrgMentorship::class, 'showRequest'])->whereUuid('mentorshipRequest')->name('show');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('{mentorshipRequest}/offer', [OrgMentorship::class, 'offer'])->whereUuid('mentorshipRequest')->name('offer');
            Route::post('{mentorshipRequest}/decline', [OrgMentorship::class, 'declineRequest'])->whereUuid('mentorshipRequest')->name('decline');
        });
    });
