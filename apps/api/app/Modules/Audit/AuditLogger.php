<?php

namespace App\Modules\Audit;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Records audit entries (ARCHITECTURE 4.6).
 *
 * Never put secrets (passwords, tokens) in before/after/metadata. Callers pass
 * only the fields that changed.
 */
class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        string $action,
        ?User $actor = null,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?array $metadata = null,
    ): AuditLog {
        /** @var Request $request */
        $request = request();
        $console = app()->runningInConsole() && ! app()->runningUnitTests();

        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'metadata' => $metadata,
            'ip_address' => $console ? null : $request?->ip(),
            'user_agent' => $console ? 'console' : Str::limit((string) $request?->userAgent(), 500, ''),
        ]);
    }
}
