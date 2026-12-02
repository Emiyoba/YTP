<?php

namespace App\Modules\Registry\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Registry\Models\RegistryAccess;
use App\Modules\Registry\Services\RegistryAccessLogger;
use App\Modules\Registry\Services\RegistryProfile;
use App\Modules\Registry\Support\RegistryReasons;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Registry access (M2 Stage 8.2, D-034, D-042, D-091, D-098). Every search, profile access and
 * document access needs the permission and a reason, and writes one access-log row plus one audit
 * entry. A missing permission or an unavailable document is recorded as denied; a missing reason is
 * a 422 and writes nothing. The permission is checked here, not in route middleware, so that refusals
 * are recorded.
 */
class RegistryController extends Controller
{
    private const SEARCH_LIMIT = 20;

    public function __construct(
        private readonly RegistryAccessLogger $log,
        private readonly RegistryProfile $profiles,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! $actor->hasPermission('talent.registry.view')) {
            return $this->deny($request, RegistryAccess::SEARCH, null, null);
        }
        $input = $request->validate($this->reasonRules() + [
            'query' => ['required', 'string', 'min:2', 'max:100'],
            'province_id' => ['nullable', 'uuid'],
        ]);

        $query = trim($input['query']);
        $results = User::query()
            ->whereHas('roles', fn ($q) => $q->where('slug', 'youth'))
            ->where(function ($q) use ($query) {
                $q->whereRaw("(first_name || ' ' || last_name) ILIKE ?", ['%'.addcslashes($query, '%_\\').'%']);
                if (filter_var($query, FILTER_VALIDATE_EMAIL)) {
                    $q->orWhere('email', mb_strtolower($query));
                }
            })
            ->when($input['province_id'] ?? null, fn ($q, $p) => $q->whereHas('talentProfile', fn ($t) => $t->where('province_id', $p)))
            ->with('talentProfile.province')
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        $this->log->record($actor, RegistryAccess::SEARCH, null, null, $this->reason($input), RegistryAccess::GRANTED, ['results' => $results->count()]);

        return response()->json([
            'data' => $results->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->full_name,
                'province' => $u->talentProfile?->province?->name,
                'joined' => $u->created_at->format('Y-m'),
            ])->all(),
            'limit' => self::SEARCH_LIMIT,
        ]);
    }

    public function profile(Request $request, string $user): JsonResponse
    {
        $actor = $request->user();
        $subject = $this->youth($user);
        if (! $actor->hasPermission('talent.registry.view')) {
            return $this->deny($request, RegistryAccess::PROFILE, $subject, null);
        }
        abort_if($subject === null, 404);
        $input = $request->validate($this->reasonRules());

        $this->log->record($actor, RegistryAccess::PROFILE, $subject, null, $this->reason($input), RegistryAccess::GRANTED);

        return response()->json(['data' => $this->profiles->build($subject, $actor->hasPermission('talent.registry.documents.view'))]);
    }

    public function document(Request $request, string $user, string $document): JsonResponse
    {
        $actor = $request->user();
        $subject = $this->youth($user);
        if (! $actor->hasPermission('talent.registry.documents.view')) {
            return $this->deny($request, RegistryAccess::DOCUMENT, $subject, $document);
        }
        abort_if($subject === null, 404);
        $input = $request->validate($this->reasonRules());

        $model = $this->evidence($subject->id, $document);
        if ($model === null) {
            $this->log->record($actor, RegistryAccess::DOCUMENT, $subject, $document, $this->reason($input), RegistryAccess::DENIED, ['denied_because' => 'not_available']);

            return response()->json(['message' => 'This document is not available.'], 404);
        }

        $this->log->record($actor, RegistryAccess::DOCUMENT, $subject, $model->id, $this->reason($input), RegistryAccess::GRANTED);
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.registry.document-content', $expires, ['document' => $model->id, 'staff' => $actor->id]);

        return response()->json(['data' => ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString(), 'name' => $model->original_name]]);
    }

    /**
     * Streams the document. Reached only through the signed link (5 minutes), with the same staff
     * member's session, and re-checks the permission and the document at stream time.
     */
    public function content(Request $request, string $document): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($request->query('staff') === $actor->id && $actor->hasPermission('talent.registry.documents.view'), 404);
        $model = Document::whereKey($document)->where('purpose', 'evidence')->first();
        abort_if($model === null || $model->user_id === null || ! $model->isUsable(), 404);

        $stream = Storage::disk(config('documents.disk'))->readStream((string) $model->storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $model->mime_type,
            'Content-Length' => (string) $model->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, (string) $model->original_name, 'document.'.$model->extension),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** @return array<string, mixed> */
    private function reasonRules(): array
    {
        return [
            'reason_category' => ['required', 'string', Rule::in(array_keys(RegistryReasons::CATEGORIES))],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{reason_category: string, reason: ?string}
     */
    private function reason(array $input): array
    {
        return ['reason_category' => $input['reason_category'], 'reason' => SaveTalentProfileRequest::plainText($input['reason'])];
    }

    /** A refusal is recorded; a reason is kept only if it would have been valid. */
    private function deny(Request $request, string $type, ?User $subject, ?string $resourceId): JsonResponse
    {
        $category = $request->input('reason_category');
        $reason = is_string($request->input('reason')) ? SaveTalentProfileRequest::plainText($request->input('reason')) : null;
        $valid = is_string($category) && isset(RegistryReasons::CATEGORIES[$category]);
        $this->log->record($request->user(), $type, $subject, $resourceId !== null && preg_match('/^[0-9a-f-]{36}$/i', $resourceId) ? $resourceId : null, [
            'reason_category' => $valid ? $category : null,
            'reason' => $valid && $reason !== null && mb_strlen($reason) >= 10 ? mb_substr($reason, 0, 500) : null,
        ], RegistryAccess::DENIED, ['denied_because' => 'permission']);

        return response()->json(['message' => 'You do not have permission to do this.'], 403);
    }

    private function youth(string $id): ?User
    {
        return User::whereKey($id)->whereHas('roles', fn ($q) => $q->where('slug', 'youth'))->first();
    }

    private function evidence(string $userId, string $id): ?Document
    {
        $model = Document::whereKey($id)->where('user_id', $userId)->where('purpose', 'evidence')->first();

        return $model !== null && $model->isUsable() ? $model : null;
    }
}
