<?php

namespace App\Modules\Audit\Http;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only audit log for staff (`audit.view`). Privacy and consent events need
 * `privacy.records.view` (D-044); registry events need `registry.audit.view` (D-098). A viewer who
 * can see either protected category has each view recorded as `audit.protected_viewed` (filters
 * only, never results).
 */
class AuditLogController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'actor_id' => ['nullable', 'uuid'],
            'subject_id' => ['nullable', 'uuid'],
            'subject_type' => ['nullable', 'string', 'max:60'],
            'outcome' => ['nullable', 'in:granted,denied'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $privacy = $user->hasPermission('privacy.records.view');
        $registry = $user->hasPermission('registry.audit.view');

        $logs = AuditLog::query()
            ->with('actor')
            ->when(! $privacy, fn ($q) => $q->where('action', 'not like', 'privacy.%'))
            ->when(! $registry, fn ($q) => $q->where('action', 'not like', 'registry.%'))
            // Prefix match, e.g. "auth." or "admin.roles_changed".
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', 'like', addcslashes($v, '%_\\').'%'))
            ->when($filters['actor_id'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($filters['subject_id'] ?? null, fn ($q, $v) => $q->where('subject_id', $v))
            ->when($filters['subject_type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($filters['outcome'] ?? null, fn ($q, $v) => $q->where('metadata->outcome', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        if ($privacy || $registry) {
            $this->audit->record('audit.protected_viewed', $user, metadata: [
                'view' => 'audit_log',
                'includes' => array_values(array_filter([$privacy ? 'privacy' : null, $registry ? 'registry' : null])),
                'filters' => array_filter($filters, fn ($v) => $v !== null),
            ]);
        }

        return AuditLogResource::collection($logs);
    }
}
