<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Services\LearningDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The staff learning dashboard (M8.10, N13, D-262), for `learning.monitor`: counts and states, never a learner. */
class AdminLearningDashboardController extends Controller
{
    public function show(Request $request, LearningDashboard $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->for($request->user())]);
    }
}
