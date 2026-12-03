<?php

use App\Modules\Opportunities\Http\Controllers\InvitationController;
use App\Modules\Opportunities\Http\Controllers\OrganisationController;
use Illuminate\Support\Facades\Route;

/*
| M3 Jobs and Internships (D-102), under /api/v1 (included from routes/api.php).
| M3.1: employer organisations and membership. Non-members get 404; owner-only actions give 403 to
| recruiters. Access to the Employer workspace needs the approved Employer role (D-030).
*/

Route::pattern('organisation', '[0-9a-fA-F-]{36}');
Route::pattern('member', '[0-9a-fA-F-]{36}');
Route::pattern('invitation', '[0-9a-fA-F-]{36}');

Route::prefix('employer')->name('api.v1.employer.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.employer.access'])
    ->group(function () {
        Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
        Route::get('organisations/{organisation}', [OrganisationController::class, 'show'])->name('organisations.show');
        Route::get('organisations/{organisation}/members', [OrganisationController::class, 'members'])->name('organisations.members');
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
        });
    });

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
