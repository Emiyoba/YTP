<?php

/*
| Versioned API routes. Everything here is served under /api/v1
| (see apiPrefix in bootstrap/app.php).
*/

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.v1.health');
