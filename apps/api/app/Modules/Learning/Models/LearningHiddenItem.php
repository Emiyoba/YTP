<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An item of a published version that a moderator hid (M8.10, N8, D-262). Learners see a marker instead of its
 * content and can still mark it done. Never a quiz (database guard). Restoring removes the row.
 *
 * @property string $id
 * @property string $item_id
 * @property string $action_id
 * @property string $reason
 * @property Carbon $hidden_at
 */
class LearningHiddenItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['item_id', 'action_id', 'reason', 'hidden_at'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    /** @param iterable<string> $itemIds @return array<string, true> the hidden ones among them */
    public static function among(iterable $itemIds): array
    {
        $ids = collect($itemIds)->values()->all();

        return $ids === [] ? [] : array_fill_keys(self::whereIn('item_id', $ids)->pluck('item_id')->all(), true);
    }
}
