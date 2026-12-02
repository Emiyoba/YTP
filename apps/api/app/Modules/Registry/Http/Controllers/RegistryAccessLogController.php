<?php

namespace App\Modules\Registry\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Registry\Models\RegistryAccess;
use App\Modules\Registry\Services\RegistryAccessLogger;
use App\Modules\Registry\Support\RegistryReasons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Who has seen registry records (M2 Stage 8.3, D-091, D-098).
 *  - staff with `registry.audit.view`: the full log, including the staff account; every view is recorded;
 *  - a young person: granted accesses to their own profile and documents, by role only, never the
 *    staff account (searches are not listed: a search opens no profile and records no subject).
 */
class RegistryAccessLogController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'actor_id' => ['nullable', 'uuid'],
            'subject_user_id' => ['nullable', 'uuid'],
            'resource_type' => ['nullable', 'in:search,profile,document'],
            'outcome' => ['nullable', 'in:granted,denied'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = RegistryAccess::query()
            ->when($filters['actor_id'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($filters['subject_user_id'] ?? null, fn ($q, $v) => $q->where('subject_user_id', $v))
            ->when($filters['resource_type'] ?? null, fn ($q, $v) => $q->where('resource_type', $v))
            ->when($filters['outcome'] ?? null, fn ($q, $v) => $q->where('outcome', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        $people = User::whereIn('id', collect($page->items())->flatMap(fn (RegistryAccess $a) => [$a->actor_id, $a->subject_user_id])->filter()->unique())
            ->get()->keyBy('id');

        $this->audit->record('audit.protected_viewed', $request->user(), metadata: [
            'view' => 'registry_access_log',
            'filters' => array_filter($filters, fn ($v) => $v !== null),
        ]);

        return response()->json([
            'data' => collect($page->items())->map(fn (RegistryAccess $a) => [
                'id' => $a->id,
                // The account may have been removed; the entry survives with its id.
                'actor' => ['id' => $a->actor_id, 'name' => $people->get($a->actor_id)?->full_name, 'email' => $people->get($a->actor_id)?->email],
                'actor_role' => $a->actor_role,
                'subject' => $a->subject_user_id ? ['id' => $a->subject_user_id, 'name' => $people->get($a->subject_user_id)?->full_name] : null,
                'resource_type' => $a->resource_type,
                'resource_id' => $a->resource_id,
                'reason_category' => $a->reason_category,
                'reason' => $a->reason,
                'outcome' => $a->outcome,
                'created_at' => $a->created_at->toIso8601ZuluString(),
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'categories' => RegistryReasons::CATEGORIES,
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        $page = RegistryAccess::where('subject_user_id', $request->user()->id)
            ->where('outcome', RegistryAccess::GRANTED)->whereIn('resource_type', [RegistryAccess::PROFILE, RegistryAccess::DOCUMENT])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25);

        $documents = Document::whereIn('id', collect($page->items())->pluck('resource_id')->filter())
            ->where('user_id', $request->user()->id)->whereNull('deleted_at')->pluck('original_name', 'id');

        return response()->json([
            'data' => collect($page->items())->map(fn (RegistryAccess $a) => [
                'id' => $a->id,
                'role' => RegistryAccessLogger::roleLabel($a->actor_role),
                'resource' => $a->resource_type === RegistryAccess::PROFILE
                    ? 'Your profile'
                    : ($documents->get((string) $a->resource_id) ?? 'A document you have since deleted'),
                'resource_type' => $a->resource_type,
                'reason_category' => RegistryReasons::CATEGORIES[$a->reason_category] ?? null,
                'reason' => $a->reason,
                'accessed_at' => $a->created_at->toIso8601ZuluString(),
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
