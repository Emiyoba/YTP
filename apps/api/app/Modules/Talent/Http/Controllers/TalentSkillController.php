<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Http\Requests\SaveTalentSkillRequest;
use App\Modules\Talent\Http\Resources\TalentSkillResource;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Services\OwnedRecords;
use App\Modules\Talent\Services\ProfileCompleteness;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in youth's own skills (D-057, D-064). Catalogue skills or the
 * user's own wording, usable immediately; no approval step. Listed as top
 * skills first, then by proficiency, then name. Completion is unaffected
 * (D-070).
 */
class TalentSkillController extends Controller
{
    private const EVENT = 'skill';

    public function __construct(
        private readonly OwnedRecords $records,
        private readonly ProfileCompleteness $completeness,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rank = array_flip(TalentSkill::PROFICIENCIES);
        $skills = TalentSkill::with(['skill.category', 'skill.replacedBy'])->where('user_id', $request->user()->id)->get()
            ->sortBy([
                fn ($a, $b) => $b->is_top <=> $a->is_top,
                fn ($a, $b) => $rank[$b->proficiency] <=> $rank[$a->proficiency],
                fn ($a, $b) => strcasecmp((string) ($a->skill?->name ?? $a->custom_name), (string) ($b->skill?->name ?? $b->custom_name)),
            ])->values();

        return response()->json([
            'data' => TalentSkillResource::collection($skills),
            'limit' => TalentSkill::MAX_PER_USER,
            'top_limit' => TalentSkill::MAX_TOP,
        ]);
    }

    public function store(SaveTalentSkillRequest $request): JsonResponse
    {
        $record = $this->guarded(fn () => $this->records->create($request->user(), TalentSkill::class, $request->forSave(), TalentSkill::MAX_PER_USER, self::EVENT));

        return $this->saved($request, $record, 201);
    }

    public function update(SaveTalentSkillRequest $request, string $skill): JsonResponse
    {
        $record = $request->record();
        $this->guarded(function () use ($request, $record) {
            if ($request->isLink()) {
                $record->fill($request->forSave())->save();
                $this->audit->record('talent.skill_linked', $request->user(), $record, metadata: ['record_id' => $record->id, 'skill_id' => $record->skill_id]);
            } else {
                $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);
            }
        });

        return $this->saved($request, $record, 200);
    }

    public function destroy(Request $request, string $skill): Response
    {
        $record = $this->records->findOwned($request->user(), TalentSkill::class, $skill);
        $this->records->delete($request->user(), TalentSkill::class, $record, self::EVENT);

        return response()->noContent();
    }

    /** Database guards (unique per user, top-skill trigger) as validation errors under races. */
    private function guarded(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['skill_id' => 'You have already added this skill.']);
        } catch (QueryException $e) {
            if ($e->getCode() === '23514') {
                throw ValidationException::withMessages(['is_top' => 'You can mark up to '.TalentSkill::MAX_TOP.' top skills. Unmark one first.']);
            }
            throw $e;
        }
    }

    private function saved(Request $request, TalentSkill $record, int $status): JsonResponse
    {
        $profile = TalentProfile::where('user_id', $request->user()->id)->first();

        return response()->json([
            'data' => new TalentSkillResource($record->fresh()),
            'completeness' => $this->completeness->for($profile, $request->user()),
        ], $status);
    }
}
