<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\ReconciliationFinding;
use App\Modules\Finance\Models\ReconciliationRun;
use App\Modules\Finance\Services\FinanceRefused;
use App\Modules\Finance\Services\Reconciliation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reconciliation findings, runs on demand and resolutions with a note (M4.5, D-121). */
class ReconciliationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'cleared', 'resolved'])]]);
        $page = ReconciliationFinding::where('status', $data['status'] ?? 'open')->orderBy('first_seen_at')->paginate(50);
        $last = ReconciliationRun::latest('started_at')->first();

        return response()->json([
            'data' => $page->getCollection()->map(fn (ReconciliationFinding $f) => [
                'id' => $f->id, 'check' => $f->check, 'description' => Reconciliation::CHECKS[$f->check] ?? $f->check,
                'subject_type' => $f->subject_type, 'subject_id' => $f->subject_id, 'subject_reference' => $f->subject_reference,
                'details' => $f->details, 'status' => $f->status,
                'first_seen_at' => $f->first_seen_at->toIso8601String(), 'last_seen_at' => $f->last_seen_at->toIso8601String(),
                'closed_at' => $f->closed_at?->toIso8601String(), 'resolution_note' => $f->resolution_note,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
                'last_run' => $last === null ? null : ['started_at' => $last->started_at->toIso8601String(), 'finished_at' => $last->finished_at?->toIso8601String(), 'trigger' => $last->trigger, 'open' => $last->open_findings, 'new' => $last->new_findings, 'cleared' => $last->cleared_findings]],
        ]);
    }

    public function run(Request $request, Reconciliation $reconciliation): JsonResponse
    {
        $run = $reconciliation->run('manual', $request->user());

        return response()->json(['data' => ['open' => $run->open_findings, 'new' => $run->new_findings, 'cleared' => $run->cleared_findings, 'finished_at' => $run->finished_at?->toIso8601String()]]);
    }

    public function resolve(Request $request, Reconciliation $reconciliation, string $finding): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);
        try {
            $row = $reconciliation->resolve($request->user(), $finding, trim($data['note']));
        } catch (FinanceRefused $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['id' => $row->id, 'status' => $row->status]]);
    }
}
