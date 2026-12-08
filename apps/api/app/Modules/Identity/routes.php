<?php

/*
| Identity module routes, under /api/v1 (included from routes/api.php).
|
| Middleware:
|   auth:sanctum   signed-in (SPA session cookie)
|   active         suspended accounts are signed out (EnsureAccountIsActive)
|   verified       email address confirmed
|   can:<perm>     permission from config/rbac.php
*/

use App\Modules\Audit\Http\AuditLogController;
use App\Modules\Identity\Http\Controllers\AccountController;
use App\Modules\Identity\Http\Controllers\Admin\UserController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\EmailVerificationController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\PasswordResetController;
use App\Modules\Identity\Http\Controllers\RoleRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('api.v1.auth.')->group(function () {
    // Signing in again while signed in simply replaces the session.
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth-register')->name('register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login')->name('login');

    Route::middleware('throttle:auth-password')->group(function () {
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->name('password.email');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
    });

    Route::post('email/verify', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:auth-verification')->name('verification.verify');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        // M3.10: one request at a time per session, so a request still running (the unread count) cannot
        // save the signed-in session back after logout destroyed it.
        Route::post('logout', [AuthController::class, 'logout'])->block(5, 5)->name('logout');
        Route::post('email/resend', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:auth-verification')->name('verification.send');
    });
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('me', [MeController::class, 'show'])->name('api.v1.me');
    Route::put('me/workspace', [MeController::class, 'switchWorkspace'])->middleware('verified')->name('api.v1.me.workspace');

    // Account self-service. Name and email may be fixed before verification.
    Route::patch('me/profile', [AccountController::class, 'updateProfile'])->name('api.v1.me.profile');
    Route::middleware('throttle:auth-account')->group(function () {
        Route::put('me/email', [AccountController::class, 'updateEmail'])->name('api.v1.me.email');
        Route::put('me/password', [AccountController::class, 'updatePassword'])->name('api.v1.me.password');
    });

    // Requests for Employer, Mentor, Training Partner (D-030). Pending = no access.
    Route::get('me/role-requests', [RoleRequestController::class, 'mine'])->name('api.v1.me.role-requests');
    Route::post('me/role-requests', [RoleRequestController::class, 'submit'])
        ->middleware(['verified', 'throttle:auth-account'])->name('api.v1.me.role-requests.submit');
});

// IAZ administration. Every route also authorises per action (UserPolicy).
Route::pattern('user', '[0-9a-fA-F-]{36}');
Route::pattern('roleRequest', '[0-9a-fA-F-]{36}');
Route::prefix('admin')->name('api.v1.admin.')
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:workspace.admin.access'])
    ->group(function () {
        Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
        Route::get('users/{user}', [UserController::class, 'show'])->middleware('can:users.view')->name('users.show');
        Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->middleware('can:users.manage')->name('users.suspend');
        Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->middleware('can:users.manage')->name('users.reactivate');
        Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->middleware('can:roles.assign')->name('users.roles');
        Route::get('roles', [UserController::class, 'roles'])->middleware('can:users.view')->name('roles.index');
        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit.index');

        Route::middleware('can:role_requests.review')->group(function () {
            Route::get('role-requests', [RoleRequestController::class, 'index'])->name('role-requests.index');
            Route::post('role-requests/{roleRequest}/approve', [RoleRequestController::class, 'approve'])->name('role-requests.approve');
            Route::post('role-requests/{roleRequest}/reject', [RoleRequestController::class, 'reject'])->name('role-requests.reject');
        });
    });
