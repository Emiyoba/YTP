<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCertificateEvent as Event;
use App\Modules\Learning\Services\Certificates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** M8.8 (L10, L11): revoke, reissue and appeals, for people with `learning.certificates.manage`. */
class AdminCertificateController extends Controller
{
    public function __construct(private readonly Certificates $certificates) {}

    /** Find by reference (as typed), or list the open appeals. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['reference' => ['nullable', 'string', 'max:40']]);
        $query = Certificate::query();
        if ($request->filled('reference')) {
            $query->where('reference', Certificate::normalise((string) $request->input('reference')));
        } else {
            $query->whereRaw('false');
        }

        return response()->json(['data' => $query->limit(1)->get()->map(fn (Certificate $c) => $this->row($c))->all()]);
    }

    public function appeals(): JsonResponse
    {
        return response()->json(['data' => Certificate::where('status', Certificate::REVOKED)->whereNotNull('appeal_text')->whereNull('appeal_outcome')
            ->orderBy('appealed_at')->limit(100)->get()->map(fn (Certificate $c) => $this->row($c))->all()]);
    }

    public function show(string $certificate): JsonResponse
    {
        $c = $this->certificates->find($certificate);

        return response()->json(['data' => [
            ...$this->row($c),
            'revocation_reason' => $c->revocation_reason, 'revoked_by' => $c->revoked_by,
            'appeal' => $c->appeal_text === null ? null : [
                'text' => $c->appeal_text, 'appealed_at' => $c->appealed_at?->toIso8601ZuluString(), 'outcome' => $c->appeal_outcome,
                'reason' => $c->appeal_reason, 'decided_by' => $c->appeal_decided_by, 'decided_at' => $c->appeal_decided_at?->toIso8601ZuluString(),
            ],
            'replaces' => $c->predecessor === null ? null : ['id' => $c->predecessor->id, 'reference' => Certificate::display($c->predecessor->reference)],
            'replaced_by' => $c->successor === null ? null : ['id' => $c->successor->id, 'reference' => Certificate::display($c->successor->reference)],
            'events' => $c->events->map(fn (Event $e) => ['event' => $e->event, 'reason' => $e->reason, 'at' => $e->created_at->toIso8601ZuluString(), 'by_me' => $e->actor_id === request()->user()->id])->all(),
            'can_decide' => $c->status === Certificate::REVOKED && $c->appeal_text !== null && $c->appeal_outcome === null && $c->revoked_by !== request()->user()->id,
        ]]);
    }

    public function revoke(Request $request, string $certificate): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $this->certificates->revoke($request->user(), $certificate, $data['reason']);

        return $this->show($certificate);
    }

    public function reissue(Request $request, string $certificate): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:200'], 'reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $new = $this->certificates->reissue($request->user(), $certificate, $data['name'], $data['reason']);

        return $this->show($new->id);
    }

    public function decide(Request $request, string $certificate): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:kept,restored'], 'reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $this->certificates->decide($request->user(), $certificate, $data['outcome'] === 'restored', $data['reason']);

        return $this->show($certificate);
    }

    /** @return array<string, mixed> */
    private function row(Certificate $c): array
    {
        return [
            'id' => $c->id, 'kind' => $c->kind, 'reference' => Certificate::display($c->reference), 'status' => $c->status,
            'holder_name' => $c->holder_name, 'course_title' => $c->course_title, 'version_no' => $c->version_no, 'provider_name' => $c->provider_name,
            'issued_at' => $c->issued_at->toIso8601ZuluString(), 'revoked_at' => $c->revoked_at?->toIso8601ZuluString(),
            'appealed_at' => $c->appealed_at?->toIso8601ZuluString(),
        ];
    }
}
