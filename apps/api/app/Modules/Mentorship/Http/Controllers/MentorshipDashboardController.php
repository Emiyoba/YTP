<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Services\Dashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M7.10 (D-205): the mentor's and the mentee's dashboard across their open mentorships. */
class MentorshipDashboardController extends Controller
{
    public function __construct(private readonly Dashboard $dashboard) {}

    public function show(Request $request): JsonResponse
    {
        $as = $request->validate(['as' => ['nullable', Rule::in(['mentee', 'mentor'])]])['as'] ?? 'mentee';
        abort_if($as === 'mentor' && ! $request->user()->hasPermission('mentorship.mentor'), 403);

        return response()->json(['data' => $this->dashboard->for($request->user(), $as)]);
    }
}
