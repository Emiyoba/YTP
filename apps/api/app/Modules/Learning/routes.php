<?php

use App\Modules\Learning\Http\Controllers\AdminCategoryController as Categories;
use App\Modules\Learning\Http\Controllers\AdminProviderController as AdminProviders;
use App\Modules\Learning\Http\Controllers\AdminVideoHostController as VideoHosts;
use App\Modules\Learning\Http\Controllers\CourseAuthoringController as Authoring;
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
                Route::post('files', [Authoring::class, 'upload'])->middleware('throttle:documents-upload')->name('files.store');
                Route::put('image', [Authoring::class, 'image'])->name('image');
                Route::put('instructors', [Authoring::class, 'setInstructors'])->name('instructors.set');
                Route::put('instructors/me', [Authoring::class, 'showMyName'])->name('instructors.me');
            });
        });
    });

    // The file itself: a signed, 5-minute link that also needs the reader's session (M8.3).
    Route::get('learning/files/{document}/content', [Authoring::class, 'content'])->whereUuid('document')->middleware('signed')->name('api.v1.learning.files.content');
});
