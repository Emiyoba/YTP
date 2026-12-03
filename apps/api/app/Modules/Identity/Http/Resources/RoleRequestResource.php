<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\RoleRequest;
use App\Modules\Opportunities\Models\OrganisationMember;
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
            // M3.2: reviewing an Employer request shows the person's organisations and their verification.
            'organisations' => $this->when($forAdmin && $rr->role->slug === 'employer', fn () => OrganisationMember::with('organisation')
                ->where('user_id', $rr->user_id)->orderBy('joined_at')->get()
                ->map(fn (OrganisationMember $m) => [
                    'id' => $m->organisation->id,
                    'name' => $m->organisation->name,
                    'role' => $m->role,
                    'verification_status' => $m->organisation->verification_status,
                ])->all()),
        ];
    }
}
