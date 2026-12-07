<?php

namespace App\Modules\Opportunities\Http\Resources;

use App\Modules\Opportunities\Http\Requests\SavePostingRequest;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\PostingRevision;
use App\Modules\Opportunities\Models\PostingSkill;
use App\Modules\Opportunities\Services\Postings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A posting as the organisation's members see it (M3.3). `can_manage` is set by the controller. @mixin Posting */
class PostingResource extends JsonResource
{
    public bool $canManage = false;

    public bool $summary = false;

    public function withAccess(bool $canManage, bool $summary = false): static
    {
        $this->canManage = $canManage;
        $this->summary = $summary;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Posting $p */
        $p = $this->resource;
        $base = [
            'id' => $p->id,
            'type' => $p->type,
            'title' => $p->title,
            'status' => $p->effectiveStatus(),
            'closing_date' => $p->closes_at?->setTimezone(SavePostingRequest::TIMEZONE)->toDateString(),
            'published_at' => $p->published_at?->toIso8601ZuluString(),
            'created_by' => $p->creator?->full_name,
            'can_manage' => $this->canManage,
            // M3.6: visible, hidden or removed by YTP moderation.
            'moderation_status' => $p->moderation_status,
            'updated_at' => $p->updated_at->toIso8601ZuluString(),
        ];
        if ($this->summary) {
            return $base;
        }
        $missing = $p->missingForPublication();

        return $base + [
            'description' => $p->description,
            'responsibilities' => $p->responsibilities,
            'requirements' => $p->requirements,
            'education_level' => $p->education_level,
            'experience_level' => $p->experience_level,
            'province' => $p->province ? ['id' => $p->province->id, 'name' => $p->province->name] : null,
            'town' => $p->town,
            'work_arrangement' => $p->work_arrangement,
            'employment_type' => $p->employment_type,
            'openings' => $p->openings,
            'opens_on' => $p->opens_on?->toDateString(),
            'questions' => $p->questions ?? [],
            'pay_min' => $p->pay_min,
            'pay_max' => $p->pay_max,
            'pay_period' => $p->pay_period,
            'duration_weeks' => $p->duration_weeks,
            'is_paid' => $p->is_paid,
            'supervisor_role' => $p->supervisor_role,
            'learning_objectives' => $p->learning_objectives,
            'counts_as_attachment' => $p->counts_as_attachment,
            'skills' => $p->skills->map(fn (PostingSkill $s) => [
                'skill_id' => $s->skill_id,
                'name' => $s->skill?->name ?? $s->custom_name,
                'custom' => $s->skill_id === null,
            ])->values()->all(),
            'missing' => array_map(fn (string $f) => ['field' => $f, 'label' => Postings::FIELD_LABELS[$f] ?? $f], $missing),
            'closed_at' => $p->closed_at?->toIso8601ZuluString(),
            'closed_reason' => $p->closed_reason,
            'reopened_at' => $p->reopened_at?->toIso8601ZuluString(),
            // M3.9.2 (J5): why the posting cannot be reopened now (null when it can).
            'reopen_refusal' => $p->effectiveStatus() === Posting::CLOSED ? app(Postings::class)->reopenRefusal($p) : null,
            'revisions' => $p->revisions->map(fn (PostingRevision $r) => [
                'at' => $r->created_at->toIso8601ZuluString(),
                'fields' => array_keys($r->changes),
            ])->values()->all(),
        ];
    }
}
