<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningProviderEvent;

/** JSON shapes for learning providers (M8.2). Reasons are shown to the provider; the history only to staff. */
final class LearningPresenter
{
    /** @return array<string, mixed> */
    public static function provider(LearningProvider $p): array
    {
        return [
            'id' => $p->id,
            'kind' => $p->isTrainer() ? 'trainer' : 'organisation',
            'public_name' => $p->public_name,
            'about' => $p->about,
            'status' => $p->status,
            'reason' => $p->reason,
            'decided_at' => $p->decided_at?->toIso8601ZuluString(),
            'created_at' => $p->created_at->toIso8601ZuluString(),
            'updated_at' => $p->updated_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forStaff(LearningProvider $p): array
    {
        return self::provider($p) + [
            'organisation' => $p->organisation === null ? null : [
                'id' => $p->organisation->id, 'name' => $p->organisation->name,
                'verified' => $p->organisation->isVerified(), 'suspended' => $p->organisation->isSuspended(),
            ],
            'trainer' => $p->user === null ? null : ['id' => $p->user->id, 'name' => $p->user->full_name, 'email' => $p->user->email],
        ];
    }

    /** @return array<string, mixed> */
    public static function event(LearningProviderEvent $e): array
    {
        return ['event' => $e->event, 'from_status' => $e->from_status, 'to_status' => $e->to_status, 'reason' => $e->reason, 'created_at' => $e->created_at->toIso8601ZuluString()];
    }
}
