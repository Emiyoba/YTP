<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Services\CohortReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** M8.9 (S13, X27): an agreement's sponsored cohorts, counts only, for finance staff (`entitlements.view`). */
class AdminAgreementLearningController extends Controller
{
    public function __construct(private readonly CohortReports $reports) {}

    public function show(string $agreement): JsonResponse
    {
        return response()->json(['data' => $this->reports->agreement($agreement)]);
    }

    public function csv(string $agreement): Response
    {
        $report = $this->reports->agreement($agreement);

        return response($this->reports->csv($report), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ytp-agreement-learning-'.preg_replace('/[^A-Za-z0-9-]/', '', $report['agreement']['reference']).'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
