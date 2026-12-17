<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Services\Certificates;
use App\Modules\Talent\Http\Requests\SaveCertificationRequest;
use App\Modules\Talent\Http\Resources\CertificationResource;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\OwnedRecords;
use App\Modules\Talent\Services\ProfileCompleteness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own certifications (D-048). Optional for completion. */
class CertificationController extends Controller
{
    private const EVENT = 'certification';

    public function __construct(
        private readonly OwnedRecords $records,
        private readonly ProfileCompleteness $completeness,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => CertificationResource::collection($this->records->list($request->user(), TalentCertification::class)->load('evidence.document')),
            'limit' => TalentCertification::MAX_PER_USER,
        ]);
    }

    public function store(SaveCertificationRequest $request): JsonResponse
    {
        $record = $this->records->create($request->user(), TalentCertification::class, $request->forSave(), TalentCertification::MAX_PER_USER, self::EVENT);

        return $this->saved($request, $record, 201);
    }

    public function update(SaveCertificationRequest $request, string $certification): JsonResponse
    {
        $record = $this->records->findOwned($request->user(), TalentCertification::class, $certification);
        // M8.8 (L8): a certificate issued through YTP can be removed, never edited.
        abort_if($record->source === TalentCertification::SOURCE_YTP, 409, 'Certificates issued through YTP can\'t be edited. You can remove them.');
        $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);

        return $this->saved($request, $record, 200);
    }

    public function destroy(Request $request, string $certification): Response
    {
        $record = $this->records->findOwned($request->user(), TalentCertification::class, $certification);
        app(Certificates::class)->removedFromProfile($request->user(), $record);
        $this->records->delete($request->user(), TalentCertification::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentCertification::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentCertification::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }

    private function saved(Request $request, TalentCertification $record, int $status): JsonResponse
    {
        $profile = TalentProfile::where('user_id', $request->user()->id)->first();

        return response()->json([
            'data' => new CertificationResource($record->fresh()),
            'completeness' => $this->completeness->for($profile, $request->user()),
        ], $status);
    }
}
