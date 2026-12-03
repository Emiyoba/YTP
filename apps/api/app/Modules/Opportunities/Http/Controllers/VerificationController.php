<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\Document;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\OrganisationVerificationEvent;
use App\Modules\Opportunities\Models\OrganisationVerificationRequest;
use App\Modules\Opportunities\Services\Organisations;
use App\Modules\Opportunities\Services\Verifications;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Organisation verification in the Employer workspace (M3.2, D-104). Every member sees the status
 * and history; owners manage evidence, submit and withdraw. Evidence files open through signed,
 * session-bound links for owners and reviewers only.
 */
class VerificationController extends Controller
{
    /** History reasons shown to the organisation (a reviewer's note on approval stays internal). */
    private const SHARED_REASONS = [Organisation::CHANGES_REQUESTED, Organisation::REJECTED, Organisation::EXPIRED, Organisation::UNVERIFIED];

    public function __construct(
        private readonly Organisations $organisations,
        private readonly Verifications $verifications,
    ) {}

    public function show(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);

        return response()->json(['data' => $this->overview($member->organisation, $member)]);
    }

    public function addEvidence(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $request->validate([
            'file' => ['required', 'file', 'max:'.intdiv((int) config('documents.max_file_bytes'), 1024)],
            'kind' => ['required', 'string', Rule::in(array_keys(OrganisationEvidence::KINDS))],
        ], ['file.max' => 'The file must be 5 MB or smaller.']);
        $this->verifications->addEvidence($request->user(), $member->organisation, $request->file('file'), (string) $request->input('kind'));

        return response()->json(['data' => $this->overview($member->organisation->fresh(), $member)], 201);
    }

    public function removeEvidence(Request $request, string $organisation, string $evidence): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $this->verifications->removeEvidence($request->user(), $member->organisation, $evidence);

        return response()->json(['data' => $this->overview($member->organisation->fresh(), $member)]);
    }

    public function downloadEvidence(Request $request, string $organisation, string $evidence): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $model = OrganisationEvidence::with(['document', 'organisation'])->where('organisation_id', $member->organisation_id)->whereKey($evidence)->firstOrFail();

        return response()->json(['data' => $this->verifications->evidenceLink($request->user(), $model, false)]);
    }

    public function submit(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $request->merge(collect(['representative_name', 'representative_position'])
            ->filter(fn (string $f) => is_string($request->input($f)))
            ->mapWithKeys(fn (string $f) => [$f => SaveTalentProfileRequest::plainText($request->input($f))])->all());
        $data = $request->validate([
            'representative_name' => ['required', 'string', 'min:2', 'max:150'],
            'representative_position' => ['required', 'string', 'min:2', 'max:100'],
            'declaration' => ['accepted'],
        ], ['declaration.accepted' => 'Confirm the declaration to submit.']);
        $this->verifications->submit($request->user(), $member->organisation, $data['representative_name'], $data['representative_position']);

        return response()->json(['data' => $this->overview($member->organisation->fresh(), $member)], 201);
    }

    public function withdraw(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $this->verifications->withdraw($request->user(), $member->organisation);

        return response()->json(['data' => $this->overview($member->organisation->fresh(), $member)]);
    }

    /**
     * Streams an evidence file. Reached only through a signed 5-minute link, with the same person's
     * session; re-checks that they may open it (owner or reviewer) and that the file is clean.
     */
    public function content(Request $request, string $evidence): StreamedResponse
    {
        $viewer = $request->user();
        $model = OrganisationEvidence::with('document')->find($evidence);
        abort_unless($model !== null && $request->query('viewer') === $viewer->id && $this->verifications->canOpen($viewer, $model), 404);
        $document = $model->document;
        abort_unless($document->isUsable(), 404);
        $stream = Storage::disk(config('documents.disk'))->readStream((string) $document->storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) $document->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, (string) $document->original_name, 'evidence.'.$document->extension),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** A document's state in plain terms (shared with the review screens). */
    public static function fileStatus(Document $document): string
    {
        return match (true) {
            $document->deleted_at !== null => 'removed',
            $document->isUsable() => 'clean',
            $document->scan_status === Document::PENDING => 'checking',
            $document->scan_status === Document::FAILED => 'failed',
            default => 'rejected',
        };
    }

    /** @return array<string, mixed> */
    private function overview(Organisation $organisation, OrganisationMember $member): array
    {
        $isOwner = $member->isOwner();
        $evidence = OrganisationEvidence::with('document')->where('organisation_id', $organisation->id)->orderBy('created_at')->get();
        $provided = $evidence->pluck('kind')->unique()->all();
        $request = OrganisationVerificationRequest::where('organisation_id', $organisation->id)->latest('created_at')->latest('id')->first();

        return [
            'status' => $organisation->verification_status,
            'verified_at' => $organisation->verified_at?->toIso8601ZuluString(),
            'expires_at' => $organisation->verification_expires_at?->toIso8601ZuluString(),
            'locked' => $organisation->isLocked(),
            'can_submit' => $isOwner && in_array($organisation->verification_status, Organisation::CAN_SUBMIT, true),
            'checklist' => collect(OrganisationEvidence::allowedKinds($organisation->type))->map(fn (string $kind) => [
                'kind' => $kind,
                'label' => OrganisationEvidence::KINDS[$kind],
                'required' => $kind !== 'other',
                'provided' => in_array($kind, $provided, true),
            ])->all(),
            'evidence' => $isOwner ? $evidence->map(fn (OrganisationEvidence $e) => [
                'id' => $e->id,
                'kind' => $e->kind,
                'kind_label' => OrganisationEvidence::KINDS[$e->kind],
                'name' => $e->document->original_name,
                'size_bytes' => $e->document->size_bytes,
                'status' => self::fileStatus($e->document),
                'uploaded_at' => $e->created_at->toIso8601ZuluString(),
            ])->all() : [],
            'request' => $request ? [
                'id' => $request->id,
                'status' => $request->status,
                'representative_name' => $isOwner ? $request->representative_name : null,
                'representative_position' => $isOwner ? $request->representative_position : null,
                'submitted_at' => $request->created_at->toIso8601ZuluString(),
                'decided_at' => $request->decided_at?->toIso8601ZuluString(),
                'decision_reason' => in_array($request->status, [Organisation::CHANGES_REQUESTED, Organisation::REJECTED], true) ? $request->decision_reason : null,
            ] : null,
            'history' => OrganisationVerificationEvent::where('organisation_id', $organisation->id)->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
                ->map(fn (OrganisationVerificationEvent $e) => [
                    'from' => $e->from_status,
                    'to' => $e->to_status,
                    'at' => $e->created_at->toIso8601ZuluString(),
                    'reason' => in_array($e->to_status, self::SHARED_REASONS, true) ? $e->reason : null,
                ])->all(),
            'declaration' => OrganisationVerificationRequest::DECLARATION,
            'max_files' => OrganisationEvidence::MAX_PER_ORGANISATION,
        ];
    }
}
