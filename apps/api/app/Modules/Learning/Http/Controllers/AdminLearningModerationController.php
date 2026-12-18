<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningAppeal as Appeal;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningModerationAction as Action;
use App\Modules\Learning\Models\LearningReport as Report;
use App\Modules\Learning\Services\CourseFiles;
use App\Modules\Learning\Services\LearningModeration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Learning moderation for staff with `learning.moderate` (M8.10, N8 to N12, N16, D-262): the queue of open reports,
 * one report with what it concerns, actions with a required reason, dismissing, recent actions and pending appeals.
 */
class AdminLearningModerationController extends Controller
{
    public function __construct(private readonly LearningModeration $moderation) {}

    public function queue(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->moderation->queue($request->user())]);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        return response()->json(['data' => $this->moderation->show($request->user(), $report)]);
    }

    public function lists(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->moderation->staffLists($request->user())]);
    }

    public function act(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(Action::ACTIONS))],
            'target_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:'.Action::MAX_REASON],
            'report_id' => ['nullable', 'uuid'],
        ]);
        abort_if(trim($data['reason']) === '', 422, 'Give the reason the provider will see.');
        $action = $this->moderation->act($request->user(), $data);

        return response()->json(['data' => ['id' => $action->id, 'action' => $action->action]], 201);
    }

    public function dismiss(Request $request, string $report): JsonResponse
    {
        $model = $this->moderation->dismiss($request->user(), $report);

        return response()->json(['data' => ['id' => $model->id, 'status' => $model->status]]);
    }

    public function decide(Request $request, string $appeal): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in([Appeal::UPHELD, Appeal::OVERTURNED])],
            'reason' => ['required', 'string', 'max:'.Action::MAX_REASON],
        ]);
        abort_if(trim($data['reason']) === '', 422, 'Give the reason the provider will see.');
        $model = $this->moderation->decideAppeal($request->user(), $appeal, $data['decision'], $data['reason']);

        return response()->json(['data' => ['id' => $model->id, 'status' => $model->status]]);
    }

    /** A short link to the file of a reported file item (design §5: moderators read the reported item). */
    public function fileLink(Request $request, string $report, CourseFiles $files): JsonResponse
    {
        $model = Report::findOrFail($report);
        abort_unless($model->target_type === 'item', 404);
        $item = Item::find($model->target_id);
        abort_if($item === null || $item->kind !== 'file' || $item->document_id === null, 404);
        $doc = Document::find($item->document_id);
        abort_if($doc === null || $doc->purpose !== 'learning', 404);

        return response()->json(['data' => $files->link($request->user(), $doc, true)]);
    }
}
