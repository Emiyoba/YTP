<?php

use App\Modules\Mentorship\Http\Controllers\MentorProfileController as Profile;
use App\Modules\Mentorship\Http\Controllers\MentorshipAccountController as Account;
use App\Modules\Mentorship\Http\Controllers\MentorTopicController as Topics;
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
