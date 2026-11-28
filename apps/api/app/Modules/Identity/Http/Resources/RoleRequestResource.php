<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\RoleRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RoleRequest */
class RoleRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var RoleRequest $rr */
        $rr = $this->resource;
        $forAdmin = $request->is('api/v1/admin/*');

        return [
            'id' => $rr->id,
            'role' => ['slug' => $rr->role->slug, 'name' => $rr->role->name],
            'status' => $rr->status,
            'message' => $rr->message,
            'review_note' => $rr->review_note,
            'reviewed_at' => $rr->reviewed_at?->toIso8601ZuluString(),
            'created_at' => $rr->created_at->toIso8601ZuluString(),
            'user' => $this->when($forAdmin, fn () => [
                'id' => $rr->user->id,
                'full_name' => $rr->user->full_name,
                'email' => $rr->user->email,
                'email_verified' => $rr->user->hasVerifiedEmail(),
            ]),
            'reviewer' => $this->when($forAdmin && $rr->reviewed_by !== null, fn () => $rr->reviewer?->email),
        ];
    }
}
