<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Services\DataExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** A young person downloads their own data as JSON (M2 Stage 8.4, D-098). Rate-limited and audited. */
class DataExportController extends Controller
{
    public function __invoke(Request $request, DataExport $export, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $data = $export->for($user, $request);
        $audit->record('talent.data_exported', $user, $user, metadata: ['format' => DataExport::FORMAT]);

        return response()->json($data, 200, [
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'my-ytp-data-'.now()->format('Y-m-d').'.json'),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
