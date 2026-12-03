<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to verify an organisation (M3.2). Pending until a reviewer decides, or the owner
 * withdraws it; never changed after that (database guard).
 *
 * @property string $id
 * @property string $organisation_id
 * @property ?string $submitted_by
 * @property string $representative_name
 * @property string $representative_position
 * @property string $declaration_version
 * @property list<array{evidence_id: string, document_id: string, kind: string}> $evidence
 * @property string $status
 * @property ?string $reviewer_id
 * @property ?string $decision_reason
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 */
class OrganisationVerificationRequest extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const WITHDRAWN = 'withdrawn';

    public const DECISIONS = ['verified', 'changes_requested', 'rejected'];

    public const DECLARATION_VERSION = 'v1';

    public const DECLARATION = 'I confirm that I am authorised to act for this organisation, and that the information and documents provided for its verification are true and complete.';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
