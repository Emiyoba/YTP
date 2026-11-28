<?php

namespace App\Modules\Audit\Http;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AuditLog $log */
        $log = $this->resource;

        return [
            'id' => $log->id,
            'action' => $log->action,
            'actor' => $log->actor_id ? [
                'id' => $log->actor_id,
                // The account may have been removed; the entry survives.
                'name' => $log->actor?->full_name,
                'email' => $log->actor?->email,
            ] : null,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'before' => $log->before,
            'after' => $log->after,
            'metadata' => $log->metadata,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'created_at' => $log->created_at->toIso8601ZuluString(),
        ];
    }
}
