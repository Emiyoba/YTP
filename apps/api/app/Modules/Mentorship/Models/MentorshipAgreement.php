<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One version of a mentorship agreement (M7.5a §4.3, D-161). The proposer's acceptance is recorded when it
 * is proposed; the other person accepts it or asks for changes. Goals travel with the version (jsonb) and
 * become `mentorship_goals` rows when it is accepted.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property int $version
 * @property string $status
 * @property string $frequency
 * @property ?string $communication
 * @property int $expected_months
 * @property string $ground_rules
 * @property list<array{id?: string, title: string, description?: ?string}> $goals
 * @property ?string $proposed_by
 * @property ?Carbon $mentor_accepted_at
 * @property ?Carbon $mentee_accepted_at
 * @property ?string $change_request
 */
class MentorshipAgreement extends Model
{
    use HasUuids;

    public const PROPOSED = 'proposed';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const ACCEPTED = 'accepted';

    public const SUPERSEDED = 'superseded';

    public const WITHDRAWN = 'withdrawn';

    public const OPEN = [self::PROPOSED, self::CHANGES_REQUESTED];

    public const MAX_GOALS = 5;

    public const DEFAULT_GROUND_RULES = 'We meet online only, through the meeting link in YTP, and never arrange to meet in person. '
        .'We treat each other with respect, keep what is shared private, give notice if we cannot attend, '
        .'and either of us may pause or end the mentorship at any time.';

    protected $fillable = ['mentorship_id', 'version', 'status', 'frequency', 'communication', 'expected_months', 'ground_rules', 'goals', 'proposed_by',
        'mentor_accepted_at', 'mentee_accepted_at'];

    protected function casts(): array
    {
        return ['goals' => 'array', 'version' => 'integer', 'expected_months' => 'integer', 'mentor_accepted_at' => 'datetime', 'mentee_accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
