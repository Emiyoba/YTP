<?php

namespace App\Modules\Registry\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Registry\Models\RegistryAccess;
use App\Modules\Registry\Support\RegistryReasons;
use Illuminate\Support\Facades\DB;

/**
 * Writes one registry access-log row and its mirrored audit entry together (D-098). The free-text
 * reason is kept in the access log only; the audit entry carries ids, the category and the outcome.
 */
class RegistryAccessLogger
{
    private const AUDIT_ACTIONS = [
        RegistryAccess::SEARCH => 'registry.searched',
        RegistryAccess::PROFILE => 'registry.profile_accessed',
        RegistryAccess::DOCUMENT => 'registry.document_accessed',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{reason_category?: ?string, reason?: ?string}  $reason
     * @param  array<string, mixed>  $extra  audit metadata (never personal content)
     */
    public function record(
        User $actor,
        string $resourceType,
        ?User $subject,
        ?string $resourceId,
        array $reason,
        string $outcome,
        array $extra = [],
    ): RegistryAccess {
        return DB::transaction(function () use ($actor, $resourceType, $subject, $resourceId, $reason, $outcome, $extra) {
            $access = RegistryAccess::create([
                'actor_id' => $actor->id,
                'actor_role' => $this->roleFor($actor, $resourceType),
                'subject_user_id' => $subject?->id,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
                'reason_category' => $reason['reason_category'] ?? null,
                'reason' => $reason['reason'] ?? null,
                'outcome' => $outcome,
            ]);

            $this->audit->record(
                $outcome === RegistryAccess::GRANTED ? self::AUDIT_ACTIONS[$resourceType] : 'registry.access_denied',
                $actor,
                $subject,
                metadata: array_filter([
                    'access_id' => $access->id,
                    'resource_type' => $resourceType,
                    'resource_id' => $resourceId,
                    'reason_category' => $access->reason_category,
                    'outcome' => $outcome,
                ] + $extra, fn ($v) => $v !== null),
            );

            return $access;
        });
    }

    /** The registry role used: document access needs the verification role; otherwise the officer role is preferred. */
    private function roleFor(User $actor, string $resourceType): ?string
    {
        $order = $resourceType === RegistryAccess::DOCUMENT
            ? ['verification_officer']
            : ['registry_officer', 'verification_officer'];
        foreach ($order as $role) {
            if ($actor->hasRole($role)) {
                return $role;
            }
        }

        return null;
    }

    public static function roleLabel(?string $role): string
    {
        return RegistryReasons::ROLES[$role] ?? 'Registry staff';
    }
}
