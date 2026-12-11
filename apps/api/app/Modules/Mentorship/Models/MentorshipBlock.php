<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One person blocking another in mentorship (M7.4, K5, D-156). Works both ways: neither finds, requests or
 * mentors the other. The blocked person is never told.
 *
 * @property string $id
 * @property string $blocker_id
 * @property string $blocked_id
 * @property Carbon $created_at
 */
class MentorshipBlock extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['blocker_id', 'blocked_id'];

    /** Is either person blocking the other? */
    public static function between(string $a, string $b): bool
    {
        return self::where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))->exists();
    }

    /** Everyone blocked by, or blocking, this person (for whereNotIn). */
    public static function hiddenFrom(string $userId): Builder
    {
        return DB::table('mentorship_blocks')->where('blocker_id', $userId)->select('blocked_id as user_id')
            ->union(DB::table('mentorship_blocks')->where('blocked_id', $userId)->select('blocker_id as user_id'));
    }
}
