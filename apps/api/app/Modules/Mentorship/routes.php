<?php

use App\Modules\Mentorship\Http\Controllers\MeetingProviderController as MeetingProviders;
use App\Modules\Mentorship\Http\Controllers\MenteeRequestController as MenteeRequests;
use App\Modules\Mentorship\Http\Controllers\MentorAffiliationController as MentorAffiliations;
use App\Modules\Mentorship\Http\Controllers\MentorBookingController as Booking;
use App\Modules\Mentorship\Http\Controllers\MentorProfileController as Profile;
use App\Modules\Mentorship\Http\Controllers\MentorRequestController as MentorRequests;
use App\Modules\Mentorship\Http\Controllers\MentorshipAccountController as Account;
use App\Modules\Mentorship\Http\Controllers\MentorshipBlockController as Blocks;
use App\Modules\Mentorship\Http\Controllers\MentorshipDashboardController as Dashboard;
use App\Modules\Mentorship\Http\Controllers\MentorshipDiscoveryController as Discovery;
use App\Modules\Mentorship\Http\Controllers\MentorshipLibraryController as Library;
use App\Modules\Mentorship\Http\Controllers\MentorshipMessagesController as Messages;
use App\Modules\Mentorship\Http\Controllers\MentorshipModulesController as Modules;
use App\Modules\Mentorship\Http\Controllers\MentorshipMonitoringController as Monitoring;
use App\Modules\Mentorship\Http\Controllers\MentorshipProgrammesController as Programmes;
use App\Modules\Mentorship\Http\Controllers\MentorshipSafetyController as Safety;
use App\Modules\Mentorship\Http\Controllers\MentorshipSessionController as Sessions;
use App\Modules\Mentorship\Http\Controllers\MentorshipToolsController as Tools;
use App\Modules\Mentorship\Http\Controllers\MentorshipWorkController as Work;
use App\Modules\Mentorship\Http\Controllers\MentorTopicController as Topics;
use App\Modules\Mentorship\Http\Controllers\NoticePreferencesController as NoticePreferences;
use App\Modules\Mentorship\Http\Controllers\OrganisationMentorshipController as OrgMentorship;
use App\Modules\Mentorship\Http\Controllers\ProgrammeDeliveryController as Delivery;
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

/*
| M7.5a (M7_5_PLAN, D-161): working together. Every route checks in its service that the user is the
| mentorship's mentor or mentee, or takes part in the session. The meeting link is returned only by the
| session detail route, to participants who accepted (M7_PLAN §4.4).
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('mentorships/{mentorship}', [Work::class, 'show'])->whereUuid('mentorship')->name('mentorships.show');
    Route::get('mentorships/{mentorship}/free-times', [Sessions::class, 'freeTimes'])->whereUuid('mentorship')->name('mentorships.free-times');
    Route::get('sessions/{session}', [Sessions::class, 'show'])->whereUuid('session')->name('sessions.show');
    Route::get('sessions/{session}/calendar.ics', [Sessions::class, 'calendar'])->whereUuid('session')->name('sessions.calendar');

    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('mentorships/{mentorship}/pause', [Work::class, 'pause'])->whereUuid('mentorship')->name('mentorships.pause');
        Route::post('mentorships/{mentorship}/resume', [Work::class, 'resume'])->whereUuid('mentorship')->name('mentorships.resume');
        Route::post('mentorships/{mentorship}/agreements', [Work::class, 'proposeAgreement'])->whereUuid('mentorship')->name('agreements.propose');
        Route::post('agreements/{agreement}/accept', [Work::class, 'acceptAgreement'])->whereUuid('agreement')->name('agreements.accept');
        Route::post('agreements/{agreement}/request-changes', [Work::class, 'requestChanges'])->whereUuid('agreement')->name('agreements.request-changes');
        Route::post('goals/{goal}/milestones', [Work::class, 'createMilestone'])->whereUuid('goal')->name('milestones.store');
        Route::post('milestones/{milestone}/{action}', [Work::class, 'milestoneAction'])->whereUuid('milestone')
            ->whereIn('action', ['accept-suggestion', 'start', 'mark-done', 'confirm', 'return', 'acknowledge', 'drop'])->name('milestones.action');

        Route::post('mentorships/{mentorship}/sessions', [Sessions::class, 'store'])->whereUuid('mentorship')->name('sessions.store');
        Route::post('sessions/{session}/confirm', [Sessions::class, 'confirm'])->whereUuid('session')->name('sessions.confirm');
        Route::post('sessions/{session}/decline', [Sessions::class, 'decline'])->whereUuid('session')->name('sessions.decline');
        Route::post('sessions/{session}/reschedule', [Sessions::class, 'reschedule'])->whereUuid('session')->name('sessions.reschedule');
        Route::post('sessions/{session}/accept-reschedule', [Sessions::class, 'acceptReschedule'])->whereUuid('session')->name('sessions.accept-reschedule');
        Route::post('sessions/{session}/decline-reschedule', [Sessions::class, 'declineReschedule'])->whereUuid('session')->name('sessions.decline-reschedule');
        Route::post('sessions/{session}/cancel', [Sessions::class, 'cancel'])->whereUuid('session')->name('sessions.cancel');
        Route::post('sessions/{session}/outcome', [Sessions::class, 'outcome'])->whereUuid('session')->name('sessions.outcome');
        Route::post('sessions/{session}/dispute', [Sessions::class, 'dispute'])->whereUuid('session')->name('sessions.dispute');
        Route::put('sessions/{session}/link', [Sessions::class, 'link'])->whereUuid('session')->name('sessions.link');
    });

    Route::middleware('can:mentorship.mentor')->prefix('mentor-profile/booking')->name('profile.booking.')->group(function () {
        Route::get('/', [Booking::class, 'show'])->name('show');
        Route::put('/', [Booking::class, 'update'])->middleware('throttle:mentorship-writes')->name('update');
    });
});

Route::prefix('admin/mentorship/meeting-providers')->name('api.v1.admin.mentorship.meeting-providers.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:mentorship.settings.manage'])->group(function () {
        Route::get('/', [MeetingProviders::class, 'index'])->name('index');
        Route::post('/', [MeetingProviders::class, 'store'])->name('store');
        Route::put('{provider}', [MeetingProviders::class, 'update'])->whereUuid('provider')->name('update');
    });

/*
| M7.5b (M7_5_PLAN §4.5, D-161): between sessions. Each service checks that the user takes part. Private notes
| are read and changed only through their author's own routes (H30).
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('mentorships/{mentorship}/timeline', [Tools::class, 'timeline'])->whereUuid('mentorship')->name('mentorships.timeline');
    Route::get('mentorships/{mentorship}/summary', [Tools::class, 'summary'])->whereUuid('mentorship')->name('mentorships.summary');
    Route::get('mentorships/{mentorship}/summary.pdf', [Tools::class, 'summaryPdf'])->whereUuid('mentorship')->name('mentorships.summary-pdf');
    Route::get('shared-notes/{note}/versions', [Tools::class, 'sharedNoteVersions'])->whereUuid('note')->name('shared-notes.versions');
    Route::get('private-notes', [Tools::class, 'privateNotes'])->name('private-notes.index');
    Route::get('group-sessions', [Tools::class, 'groupSessions'])->name('group-sessions.index');

    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('sessions/{session}/agenda', [Tools::class, 'addAgendaItem'])->whereUuid('session')->name('agenda.store');
        Route::post('agenda-items/{item}/tick', [Tools::class, 'tickAgendaItem'])->whereUuid('item')->name('agenda.tick');
        Route::delete('agenda-items/{item}', [Tools::class, 'removeAgendaItem'])->whereUuid('item')->name('agenda.destroy');
        Route::put('sessions/{session}/shared-note', [Tools::class, 'saveSharedNote'])->whereUuid('session')->name('shared-notes.save');
        Route::post('sessions/{session}/respond', [Tools::class, 'respond'])->whereUuid('session')->name('sessions.respond');

        Route::post('private-notes', [Tools::class, 'addPrivateNote'])->name('private-notes.store');
        Route::put('private-notes/{note}', [Tools::class, 'updatePrivateNote'])->whereUuid('note')->name('private-notes.update');
        Route::delete('private-notes/{note}', [Tools::class, 'deletePrivateNote'])->whereUuid('note')->name('private-notes.destroy');

        Route::post('mentorships/{mentorship}/actions', [Tools::class, 'addAction'])->whereUuid('mentorship')->name('actions.store');
        Route::post('actions/{action}/done', [Tools::class, 'actionDone'])->whereUuid('action')->name('actions.done');
        Route::post('actions/{action}/reopen', [Tools::class, 'actionReopen'])->whereUuid('action')->name('actions.reopen');
        Route::post('mentorships/{mentorship}/reflections', [Tools::class, 'addReflection'])->whereUuid('mentorship')->name('reflections.store');
        Route::put('reflections/{reflection}', [Tools::class, 'updateReflection'])->whereUuid('reflection')->name('reflections.update');
        Route::delete('reflections/{reflection}', [Tools::class, 'deleteReflection'])->whereUuid('reflection')->name('reflections.destroy');

        Route::post('group-sessions', [Tools::class, 'createGroupSession'])->middleware('can:mentorship.mentor')->name('group-sessions.store');
    });
});

/*
| M7.6a (M7_6_PLAN §4.2 to §4.5, D-170): a mentor's personal library, shares with their own mentees, the
| mentee's opened and done, and milestone evidence. Every route checks the owner, the share or the mentorship
| on the server (404 otherwise). Uploads are limited to 20 a day per person (N4). Files are read only through
| the signed content route, which checks again who may read them.
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::middleware('can:mentorship.mentor')->prefix('library')->name('library.')->group(function () {
        Route::get('/', [Library::class, 'index'])->name('index');
        Route::get('{material}', [Library::class, 'show'])->whereUuid('material')->name('show');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('/', [Library::class, 'store'])->middleware(['throttle:documents-upload', 'throttle:mentorship-uploads'])->name('store');
            Route::post('{material}/versions', [Library::class, 'addVersion'])->whereUuid('material')
                ->middleware(['throttle:documents-upload', 'throttle:mentorship-uploads'])->name('versions.store');
            Route::put('{material}', [Library::class, 'update'])->whereUuid('material')->name('update');
            Route::post('{material}/archive', [Library::class, 'archive'])->whereUuid('material')->name('archive');
            Route::post('{material}/restore', [Library::class, 'restore'])->whereUuid('material')->name('restore');
            Route::delete('{material}', [Library::class, 'destroy'])->whereUuid('material')->name('destroy');
            Route::post('{material}/shares', [Library::class, 'share'])->whereUuid('material')->name('shares.store');
            Route::post('{material}/download', [Library::class, 'openOwn'])->whereUuid('material')->name('download');
        });
    });

    Route::get('mentorships/{mentorship}/materials', [Library::class, 'forMentorship'])->whereUuid('mentorship')->name('mentorships.materials');

    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::delete('material-shares/{share}', [Library::class, 'withdraw'])->whereUuid('share')->name('material-shares.destroy');
        Route::post('material-shares/{share}/download', [Library::class, 'openShare'])->whereUuid('share')->name('material-shares.download');
        Route::post('material-shares/{share}/done', [Library::class, 'done'])->whereUuid('share')->name('material-shares.done');
        Route::post('material-shares/{share}/undone', [Library::class, 'undone'])->whereUuid('share')->name('material-shares.undone');

        Route::post('milestones/{milestone}/evidence', [Library::class, 'addEvidence'])->whereUuid('milestone')
            ->middleware(['throttle:documents-upload', 'throttle:mentorship-uploads'])->name('evidence.store');
        Route::delete('milestones/{milestone}/evidence/{evidence}', [Library::class, 'removeEvidence'])->whereUuid(['milestone', 'evidence'])->name('evidence.destroy');
        Route::post('milestones/{milestone}/evidence/{evidence}/download', [Library::class, 'openEvidence'])->whereUuid(['milestone', 'evidence'])->name('evidence.download');
    });

    // The file itself: a signed, 5-minute link that also needs the reader's session.
    Route::get('files/{document}/content', [Library::class, 'content'])->whereUuid('document')->middleware('signed')->name('files.content');
});

/*
| M7.6b (M7_6_PLAN §4.3 to §4.5, D-170, N2, N7 to N9, N11): organisation libraries and modules. The library and
| module builder routes are registered twice, for a mentor and for an organisation's content managers under the
| Employer workspace; the handlers read ids by name and check the owner, the key, the "offers" mode and
| suspension on the server. Affiliated mentors share and assign an organisation's content only in mentorships
| that came through it (N9).
*/
$builder = function () {
    Route::get('modules', [Modules::class, 'index'])->name('modules.index');
    Route::get('modules/{module}', [Modules::class, 'show'])->whereUuid('module')->name('modules.show');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('modules', [Modules::class, 'store'])->name('modules.store');
        Route::put('modules/{module}', [Modules::class, 'update'])->whereUuid('module')->name('modules.update');
        Route::post('modules/{module}/publish', [Modules::class, 'publish'])->whereUuid('module')->name('modules.publish');
        Route::post('modules/{module}/archive', [Modules::class, 'archive'])->whereUuid('module')->name('modules.archive');
        Route::post('modules/{module}/items', [Modules::class, 'addItem'])->whereUuid('module')->name('modules.items.store');
        Route::put('modules/{module}/items/{item}', [Modules::class, 'updateItem'])->whereUuid(['module', 'item'])->name('modules.items.update');
        Route::post('modules/{module}/items/{item}/move', [Modules::class, 'moveItem'])->whereUuid(['module', 'item'])->name('modules.items.move');
        Route::delete('modules/{module}/items/{item}', [Modules::class, 'removeItem'])->whereUuid(['module', 'item'])->name('modules.items.destroy');
    });
};

Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () use ($builder) {
    Route::middleware('can:mentorship.mentor')->group(function () use ($builder) {
        $builder();
        Route::get('mentorships/{mentorship}/library-options', [Modules::class, 'options'])->whereUuid('mentorship')->name('mentorships.library-options');
        Route::post('mentorships/{mentorship}/modules', [Modules::class, 'assign'])->whereUuid('mentorship')->middleware('throttle:mentorship-writes')->name('mentorships.modules.store');
        Route::delete('module-assignments/{assignment}', [Modules::class, 'withdraw'])->whereUuid('assignment')->middleware('throttle:mentorship-writes')->name('module-assignments.destroy');
    });

    Route::get('mentorships/{mentorship}/modules', [Modules::class, 'forMentorship'])->whereUuid('mentorship')->name('mentorships.modules');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('module-assignments/{assignment}/items/{item}/done', [Modules::class, 'done'])->whereUuid(['assignment', 'item'])->name('module-assignments.items.done');
        Route::post('module-assignments/{assignment}/items/{item}/undone', [Modules::class, 'undone'])->whereUuid(['assignment', 'item'])->name('module-assignments.items.undone');
        Route::post('module-assignments/{assignment}/items/{item}/download', [Modules::class, 'openResource'])->whereUuid(['assignment', 'item'])->name('module-assignments.items.download');
    });
});

Route::prefix('employer/organisations/{organisation}/mentorship')->name('api.v1.employer.mentorship.')->whereUuid('organisation')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])->group(function () use ($builder) {
        Route::prefix('library')->name('library.')->group(function () {
            Route::get('/', [Library::class, 'index'])->name('index');
            Route::get('{material}', [Library::class, 'show'])->whereUuid('material')->name('show');
            Route::middleware('throttle:mentorship-writes')->group(function () {
                Route::post('/', [Library::class, 'store'])->middleware(['throttle:documents-upload', 'throttle:mentorship-uploads'])->name('store');
                Route::post('{material}/versions', [Library::class, 'addVersion'])->whereUuid('material')
                    ->middleware(['throttle:documents-upload', 'throttle:mentorship-uploads'])->name('versions.store');
                Route::put('{material}', [Library::class, 'update'])->whereUuid('material')->name('update');
                Route::post('{material}/archive', [Library::class, 'archive'])->whereUuid('material')->name('archive');
                Route::post('{material}/restore', [Library::class, 'restore'])->whereUuid('material')->name('restore');
                Route::delete('{material}', [Library::class, 'destroy'])->whereUuid('material')->name('destroy');
                Route::post('{material}/download', [Library::class, 'openOwn'])->whereUuid('material')->name('download');
            });
        });
        $builder();
    });

/*
| M7.7a (M7_7_PLAN §4.5, D-179, P2 to P9): mentorship programmes. The organisation side is in the Employer
| workspace; each action checks the member's key and, for a programme, that they manage it (404 for a programme
| they cannot see, 403 for one they see without managing it). Mentors answer invitations and offered
| participants with `mentorship.mentor`. Applicants need the adult declaration (checked in the services).
*/
Route::prefix('employer/organisations/{organisation}/mentorship/programmes')->name('api.v1.employer.mentorship.programmes.')->whereUuid('organisation')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])->group(function () {
        Route::get('/', [Programmes::class, 'index'])->name('index');
        Route::get('{programme}', [Programmes::class, 'show'])->whereUuid('programme')->name('show');
        Route::get('{programme}/applications/{application}', [Programmes::class, 'application'])->whereUuid(['programme', 'application'])->name('applications.show');
        Route::get('{programme}/members/{member}', [Programmes::class, 'member'])->whereUuid(['programme', 'member'])->name('members.show');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('/', [Programmes::class, 'store'])->name('store');
            Route::put('{programme}', [Programmes::class, 'update'])->whereUuid('programme')->name('update');
            Route::delete('{programme}', [Programmes::class, 'destroy'])->whereUuid('programme')->name('destroy');
            Route::post('{programme}/actions/{action}', [Programmes::class, 'act'])->whereUuid('programme')
                ->whereIn('action', ['publish', 'open', 'close', 'start', 'complete', 'suspend', 'resume', 'archive'])->name('act');
            Route::post('{programme}/managers', [Programmes::class, 'addManager'])->whereUuid('programme')->name('managers.store');
            Route::delete('{programme}/managers/{manager}', [Programmes::class, 'removeManager'])->whereUuid(['programme', 'manager'])->name('managers.destroy');
            Route::post('{programme}/mentors', [Programmes::class, 'inviteMentor'])->whereUuid('programme')->name('mentors.store');
            Route::post('{programme}/mentors/{mentor}/end', [Programmes::class, 'endMentor'])->whereUuid(['programme', 'mentor'])->name('mentors.end');
            Route::post('{programme}/applications/{application}/{decision}', [Programmes::class, 'decide'])->whereUuid(['programme', 'application'])
                ->whereIn('decision', ['accept', 'decline'])->name('applications.decide');
            Route::post('{programme}/members/{member}/offer', [Programmes::class, 'offer'])->whereUuid(['programme', 'member'])->name('members.offer');
            Route::post('{programme}/members/{member}/remove', [Programmes::class, 'removeMember'])->whereUuid(['programme', 'member'])->name('members.remove');
        });
    });

Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('programmes', [Programmes::class, 'discover'])->name('programmes.index');
    Route::get('programmes/{programme}', [Programmes::class, 'programme'])->whereUuid('programme')->name('programmes.show');
    Route::get('programme-applications', [Programmes::class, 'applications'])->name('programme-applications.index');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('programmes/{programme}/applications', [Programmes::class, 'apply'])->whereUuid('programme')->name('programmes.apply');
        Route::post('programme-applications/{application}/{action}', [Programmes::class, 'applicantAction'])->whereUuid('application')
            ->whereIn('action', ['withdraw', 'confirm', 'leave'])->name('programme-applications.action');
    });

    Route::middleware('can:mentorship.mentor')->group(function () {
        Route::get('programme-mentoring', [Programmes::class, 'mentorView'])->name('programme-mentoring');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('programme-invitations/{invitation}/{answer}', [Programmes::class, 'answerInvitation'])->whereUuid('invitation')
                ->whereIn('answer', ['accept', 'decline', 'leave'])->name('programme-invitations.answer');
            Route::post('programme-offers/{member}/{answer}', [Programmes::class, 'answerOffer'])->whereUuid('member')
                ->whereIn('answer', ['accept', 'decline'])->name('programme-offers.answer');
        });
    });
});

/*
| M7.7b (M7_7_PLAN §4.5, D-179, P10 to P14): running a programme. Resources, suggested milestones, programme
| sessions and supporters are changed by the programme's managers; the dashboard is for its managers (names) and
| reporting officers or administrators (totals). Supporting organisations answer invitations and offer links on
| their own mentorship page; the programme's content managers review the links. Programme mentors organise
| programme sessions and adopt suggested milestones with `mentorship.mentor`.
*/
Route::prefix('employer/organisations/{organisation}/mentorship')->name('api.v1.employer.mentorship.')->whereUuid('organisation')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])->group(function () {
        Route::get('programmes/{programme}/delivery', [Delivery::class, 'delivery'])->whereUuid('programme')->name('programmes.delivery');
        Route::get('programmes/{programme}/dashboard', [Delivery::class, 'programmeDashboard'])->whereUuid('programme')->name('programmes.dashboard');
        Route::get('programmes/{programme}/supporter-candidates', [Delivery::class, 'supporterCandidates'])->whereUuid('programme')->name('programmes.supporter-candidates');
        Route::get('programme-dashboard', [Delivery::class, 'organisationDashboard'])->name('programme-dashboard');
        Route::get('programme-contributions', [Delivery::class, 'contributions'])->name('programme-contributions.index');
        Route::get('supported-programmes', [Delivery::class, 'supported'])->name('supported-programmes.index');
        Route::middleware('throttle:mentorship-writes')->group(function () {
            Route::post('programmes/{programme}/resources', [Delivery::class, 'attachResource'])->whereUuid('programme')->name('programmes.resources.store');
            Route::delete('programmes/{programme}/resources/{resource}', [Delivery::class, 'removeResource'])->whereUuid(['programme', 'resource'])->name('programmes.resources.destroy');
            Route::post('programmes/{programme}/milestone-templates', [Delivery::class, 'saveTemplate'])->whereUuid('programme')->name('programmes.templates.store');
            Route::put('programmes/{programme}/milestone-templates/{template}', [Delivery::class, 'saveTemplate'])->whereUuid(['programme', 'template'])->name('programmes.templates.update');
            Route::post('programmes/{programme}/milestone-templates/{template}/{action}', [Delivery::class, 'templateAction'])->whereUuid(['programme', 'template'])
                ->whereIn('action', ['archive', 'up', 'down'])->name('programmes.templates.action');
            Route::post('programmes/{programme}/sessions', [Delivery::class, 'createSession'])->whereUuid('programme')->name('programmes.sessions.store');
            // M7.8b (Q13): one-way announcements to the programme's participants, mentors or both.
            Route::post('programmes/{programme}/announcements', [Delivery::class, 'announce'])->whereUuid('programme')->name('programmes.announcements.store');
            Route::post('programmes/{programme}/supporters', [Delivery::class, 'inviteSupporter'])->whereUuid('programme')->name('programmes.supporters.store');
            Route::post('programmes/{programme}/supporters/{supporter}/end', [Delivery::class, 'endSupporter'])->whereUuid(['programme', 'supporter'])->name('programmes.supporters.end');
            Route::post('programme-contributions/{contribution}/{decision}', [Delivery::class, 'reviewContribution'])->whereUuid('contribution')
                ->whereIn('decision', ['accept', 'decline'])->name('programme-contributions.review');
            Route::post('supported-programmes/{supporter}/contributions', [Delivery::class, 'contribute'])->whereUuid('supporter')->name('supported-programmes.contribute');
            Route::post('supported-programmes/{supporter}/{answer}', [Delivery::class, 'answerSupport'])->whereUuid('supporter')
                ->whereIn('answer', ['accept', 'decline', 'end'])->name('supported-programmes.answer');
        });
    });

Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified', 'can:mentorship.mentor'])->group(function () {
    Route::get('programme-mentoring/{programme}/sessions', [Delivery::class, 'mentorSessions'])->whereUuid('programme')->name('programme-mentoring.sessions');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('programme-mentoring/{programme}/sessions', [Delivery::class, 'mentorCreateSession'])->whereUuid('programme')->name('programme-mentoring.sessions.store');
        Route::post('goals/{goal}/milestones/adopt', [Delivery::class, 'adopt'])->whereUuid('goal')->name('milestones.adopt');
    });
});

/*
| M7.8a (M7_8_PLAN Q3, D-189): "Emails about mentorship", for anyone signed in (mentors, mentees and both).
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('notice-preferences', [NoticePreferences::class, 'show'])->name('notice-preferences.show');
    Route::put('notice-preferences', [NoticePreferences::class, 'update'])->middleware('throttle:mentorship-writes')->name('notice-preferences.update');
});

/*
| M7.8b (M7_8_PLAN §4.4, D-189, Q7 to Q12): a mentorship's conversation, for its mentor and mentee only (404 to
| anyone else). Sending is limited to 60 messages an hour per person by the service.
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('mentorships/{mentorship}/messages', [Messages::class, 'index'])->whereUuid('mentorship')->name('messages.index');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('mentorships/{mentorship}/messages', [Messages::class, 'store'])->whereUuid('mentorship')->name('messages.store');
        Route::post('messages/{message}/withdraw', [Messages::class, 'withdraw'])->whereUuid('message')->name('messages.withdraw');
    });
});

/*
| M7.9a (M7_9_PLAN §4.3, D-199, T2 to T8): reporting and the person's moderation notices; the staff safeguarding
| queue (`mentorship.safeguarding` or `mentorship.moderate`; sections need `mentorship.safeguarding`, checked in
| the service) and moderation (`mentorship.moderate`).
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::post('reports', [Safety::class, 'report'])->middleware('throttle:mentorship-writes')->name('reports.store');
    Route::get('moderation', [Safety::class, 'notices'])->name('moderation.index');
    Route::post('moderation/{action}/appeal', [Safety::class, 'appeal'])->whereUuid('action')->middleware('throttle:mentorship-writes')->name('moderation.appeal');
});

Route::prefix('admin/mentorship/safeguarding')->name('api.v1.admin.mentorship.safeguarding.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:mentorship.safety'])->group(function () {
        Route::get('reports', [Safety::class, 'queue'])->name('queue');
        Route::get('reports/{report}', [Safety::class, 'show'])->whereUuid('report')->name('show');
        Route::get('reports/{report}/sections/{section}', [Safety::class, 'section'])->whereUuid('report')
            ->whereIn('section', ['messages', 'agreement', 'milestones', 'sessions', 'shared_notes', 'action_items', 'reflections'])->name('section');
    });

Route::prefix('admin/mentorship/moderation')->name('api.v1.admin.mentorship.moderation.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:mentorship.moderate'])->group(function () {
        Route::get('/', [Safety::class, 'staffModeration'])->name('index');
        Route::middleware('throttle:organisation-review')->group(function () {
            Route::post('actions', [Safety::class, 'act'])->name('act');
            Route::post('reports/{report}/dismiss', [Safety::class, 'dismiss'])->whereUuid('report')->name('dismiss');
            Route::post('appeals/{appeal}/decide', [Safety::class, 'decide'])->whereUuid('appeal')->name('appeals.decide');
        });
    });

/*
| M7.9b (M7_9_PLAN §4.3, D-202, T10 to T15): private feedback, check-ins and the mentor's feedback summary; staff
| monitoring (`mentorship.monitor`) and settings (`mentorship.settings.manage`).
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('mentorships/{mentorship}/feedback', [Monitoring::class, 'pendingFeedback'])->whereUuid('mentorship')->name('feedback.pending');
    Route::get('check-ins', [Monitoring::class, 'checkins'])->name('check-ins.index');
    Route::get('feedback-summary', [Monitoring::class, 'feedbackSummary'])->middleware('can:mentorship.mentor')->name('feedback.summary');
    Route::middleware('throttle:mentorship-writes')->group(function () {
        Route::post('sessions/{session}/feedback', [Monitoring::class, 'sessionFeedback'])->whereUuid('session')->name('feedback.session');
        Route::post('mentorships/{mentorship}/feedback', [Monitoring::class, 'endFeedback'])->whereUuid('mentorship')->name('feedback.end');
        Route::post('check-ins/{checkin}', [Monitoring::class, 'answerCheckin'])->whereUuid('checkin')->name('check-ins.answer');
    });
});

/*
| M7.10 (D-205): the mentor's (`?as=mentor`, needs `mentorship.mentor`) and the mentee's dashboard.
*/
Route::prefix('mentorship')->name('api.v1.mentorship.')->middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::get('dashboard', [Dashboard::class, 'show'])->name('dashboard');
});

Route::prefix('admin/mentorship/monitoring')->name('api.v1.admin.mentorship.monitoring.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:mentorship.monitor'])->group(function () {
        Route::get('/', [Monitoring::class, 'overview'])->name('index');
        Route::get('mentorships/{mentorship}', [Monitoring::class, 'detail'])->whereUuid('mentorship')->name('detail');
        Route::post('check-ins/{checkin}/follow-up', [Monitoring::class, 'followUp'])->whereUuid('checkin')->middleware('throttle:organisation-review')->name('follow-up');
    });

Route::prefix('admin/mentorship/settings')->name('api.v1.admin.mentorship.settings.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access', 'can:mentorship.settings.manage'])->group(function () {
        Route::get('/', [Monitoring::class, 'showSettings'])->name('show');
        Route::put('/', [Monitoring::class, 'updateSettings'])->name('update');
    });
