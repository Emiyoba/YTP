<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningVersionEvent as Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A course version's authors (V6) and its history (M8.4). */
class VersionLog
{
    /** Remember that this person wrote part of this version; the first time only. */
    public static function author(string $versionId, string $userId): void
    {
        DB::table('learning_version_authors')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'version_id' => $versionId, 'user_id' => $userId, 'first_at' => now(),
        ]);
    }

    /** Move a locked version to `$to` and record the step. */
    public static function move(Version $version, string $to, string $event, ?User $actor, ?string $reason = null, array $extra = [], ?string $reviewId = null): Version
    {
        $from = $version->status;
        $version->forceFill(['status' => $to, ...$extra])->save();
        self::event($version, $event, $from, $to, $actor, $reason, $reviewId);

        return $version;
    }

    public static function event(Version $version, string $event, ?string $from, ?string $to, ?User $actor, ?string $reason = null, ?string $reviewId = null): void
    {
        Event::create(['version_id' => $version->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'actor_id' => $actor?->id, 'reason' => $reason, 'review_id' => $reviewId]);
    }
}
