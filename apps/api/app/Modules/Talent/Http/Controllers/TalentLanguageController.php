<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Http\Requests\SaveTalentLanguageRequest;
use App\Modules\Talent\Http\Resources\TalentLanguageResource;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\OwnedRecords;
use App\Modules\Talent\Services\ProfileCompleteness;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in youth's own languages (D-058, D-065, D-069): reference or
 * custom, spoken or signed, in the user's order, at most 15 in total.
 * Completion is unaffected (D-070).
 */
class TalentLanguageController extends Controller
{
    private const EVENT = 'language';

    public function __construct(
        private readonly OwnedRecords $records,
        private readonly ProfileCompleteness $completeness,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $list = TalentLanguage::with('language')->where('user_id', $request->user()->id)->orderBy('position')->orderBy('created_at')->get();

        return response()->json(['data' => TalentLanguageResource::collection($list), 'limit' => TalentLanguage::MAX_PER_USER]);
    }

    public function store(SaveTalentLanguageRequest $request): JsonResponse
    {
        $record = $this->unique(fn () => $this->records->create($request->user(), TalentLanguage::class, $request->forSave(), TalentLanguage::MAX_PER_USER, self::EVENT));

        return $this->saved($request, $record, 201);
    }

    public function update(SaveTalentLanguageRequest $request, string $language): JsonResponse
    {
        $record = $request->record();
        $this->unique(function () use ($request, $record) {
            if ($request->isLink()) {
                $record->fill($request->forSave())->save();
                $this->audit->record('talent.language_linked', $request->user(), $record, metadata: ['record_id' => $record->id, 'language_id' => $record->language_id]);
            } else {
                $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);
            }
        });

        return $this->saved($request, $record, 200);
    }

    public function destroy(Request $request, string $language): Response
    {
        $record = $this->records->findOwned($request->user(), TalentLanguage::class, $language);
        $this->records->delete($request->user(), TalentLanguage::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentLanguage::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentLanguage::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }

    private function unique(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['language_id' => 'You have already added this language.']);
        }
    }

    private function saved(Request $request, TalentLanguage $record, int $status): JsonResponse
    {
        $profile = TalentProfile::where('user_id', $request->user()->id)->first();

        return response()->json([
            'data' => new TalentLanguageResource($record->fresh()),
            'completeness' => $this->completeness->for($profile, $request->user()),
        ], $status);
    }
}
