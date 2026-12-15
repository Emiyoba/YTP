<?php

/*
| Versioned API routes. Everything here is served under /api/v1
| (see apiPrefix in bootstrap/app.php). Module routes live in their module.
*/

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.v1.health');

require app_path('Modules/Identity/routes.php');
require app_path('Modules/Talent/routes.php');
require app_path('Modules/Documents/routes.php');
require app_path('Modules/Cvs/routes.php');
require app_path('Modules/Registry/routes.php');
require app_path('Modules/Opportunities/routes.php');
require app_path('Modules/Payments/routes.php');
require app_path('Modules/Credits/routes.php');
require app_path('Modules/Finance/routes.php');
require app_path('Modules/Entitlements/routes.php');
require app_path('Modules/Mentorship/routes.php');
require app_path('Modules/Learning/routes.php');
