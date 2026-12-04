<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A report about a posting or an organisation (M3.6, D-110): by a signed-in person, who stays
 * anonymous to the organisation, or an automatic flag.
 *
 * @property string $id
 * @property ?string $reporter_id
 * @property bool $automatic
 * @property string $organisation_id
 * @property ?string $posting_id
 * @property ?string $invitation_id
 * @property string $reason
 * @property ?string $details
 * @property string $status
 * @property ?string $handled_by
 * @property ?Carbon $handled_at
 * @property Carbon $created_at
 */
class OpportunityReport extends Model
{
    use HasUuids;

    public const REASONS = [
        'fraud' => 'Fraud or a scam',
        'misleading' => 'Misleading information',
        'discriminatory' => 'Discriminatory',
        'unpaid_as_paid' => 'Unpaid work presented as paid',
        'asks_for_money' => 'Asks applicants for money',
        'contact_in_title' => 'Contact details in the title',
        'other' => 'Something else',
    ];

    /** Reasons people can choose (the others are automatic flags too). */
    public const PERSON_REASONS = ['fraud', 'misleading', 'discriminatory', 'unpaid_as_paid', 'asks_for_money', 'other'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<Posting, $this> */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }

    /** M3.7: the invitation a young person reported. @return BelongsTo<TalentInvitation, $this> */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(TalentInvitation::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
