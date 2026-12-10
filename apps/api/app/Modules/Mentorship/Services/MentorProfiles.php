<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorAvailabilityRule;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Skill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mentor profiles (M7.2, M7_1_DESIGN §9, D-146). Every change goes through here: the profile's state
 * moves (§6), the publishing conditions, the list limits and the audit entries. Callers have already
 * checked `mentorship.mentor`; the role-loss pause is the only change made without it.
 */
class MentorProfiles
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function of(User $user): ?MentorProfile
    {
        return MentorProfile::where('user_id', $user->id)->first();
    }

    /**
     * Create the profile on first save, or update it. Lists and availability, when given, replace what
     * was there.
     *
     * @param  array<string, mixed>  $data  validated input
     */
    public function save(User $user, array $data): MentorProfile
    {
        return DB::transaction(function () use ($user, $data) {
            $profile = MentorProfile::where('user_id', $user->id)->lockForUpdate()->first();
            $created = $profile === null;
            $profile ??= new MentorProfile(['user_id' => $user->id]);

            if (in_array($profile->status, [MentorProfile::HIDDEN], true)) {
                throw ValidationException::withMessages(['profile' => 'Your profile is hidden by YTP moderation and cannot be changed until the review ends.']);
            }

            $fields = array_intersect_key($data, array_flip(['headline', 'bio', 'experience_band', 'max_active_mentees', 'accepting_mentees', 'discoverable']));
            $before = $created ? null : array_intersect_key($profile->only(array_keys($fields)), $fields);
            $profile->fill($fields)->save();

            $lists = [];
            foreach (['skills' => [Skill::class, MentorProfile::MAX_SKILLS], 'industries' => [Industry::class, MentorProfile::MAX_INDUSTRIES], 'languages' => [Language::class, MentorProfile::MAX_LANGUAGES]] as $key => [$model, $max]) {
                if (array_key_exists($key, $data)) {
                    $ids = $this->activeIds($model, $data[$key], $key, $max, $profile->{$key}()->pluck('id')->all());
                    $profile->{$key}()->sync(collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());
                    $lists[$key] = count($ids);
                }
            }
            if (array_key_exists('topics', $data)) {
                $ids = $this->activeIds(MentorTopic::class, $data['topics'], 'topics', MentorProfile::MAX_TOPICS, $profile->topics()->pluck('mentor_topics.id')->all());
                $profile->topics()->sync($ids);
                $lists['topics'] = count($ids);
            }
            if (array_key_exists('availability', $data)) {
                $rules = $this->availability($data['availability']);
                MentorAvailabilityRule::where('mentor_profile_id', $profile->id)->delete();
                foreach ($rules as $rule) {
                    MentorAvailabilityRule::create($rule + ['mentor_profile_id' => $profile->id]);
                }
                $lists['availability'] = count($rules);
            }

            if ($profile->status === MentorProfile::PUBLISHED && $this->missing($user, $profile) !== []) {
                throw ValidationException::withMessages(['profile' => 'A published profile must keep a headline, a description, at least one topic and one language. Pause it first to remove them.']);
            }

            $this->audit->record($created ? 'mentorship.profile.created' : 'mentorship.profile.updated', $user, $profile,
                $before, $fields ?: null, $lists ? ['lists' => $lists] : null);

            return $profile->fresh();
        });
    }

    public function publish(User $user): MentorProfile
    {
        return $this->move($user, 'mentorship.profile.published', function (MentorProfile $profile) use ($user) {
            if (! in_array($profile->status, [MentorProfile::DRAFT, MentorProfile::PAUSED, MentorProfile::ARCHIVED], true)) {
                throw ValidationException::withMessages(['profile' => $profile->status === MentorProfile::PUBLISHED
                    ? 'Your profile is already published.'
                    : 'Your profile is hidden by YTP moderation and cannot be published until the review ends.']);
            }
            if ($missing = $this->missing($user, $profile)) {
                throw ValidationException::withMessages(['profile' => 'Before publishing, add: '.implode(', ', $missing).'.']);
            }
            $profile->forceFill(['status' => MentorProfile::PUBLISHED, 'paused_reason' => null, 'published_at' => $profile->published_at ?? now()])->save();
        });
    }

    public function pause(User $user): MentorProfile
    {
        return $this->move($user, 'mentorship.profile.paused', function (MentorProfile $profile) {
            if ($profile->status !== MentorProfile::PUBLISHED) {
                throw ValidationException::withMessages(['profile' => 'Only a published profile can be paused.']);
            }
            $profile->forceFill(['status' => MentorProfile::PAUSED, 'paused_reason' => 'by_mentor'])->save();
        });
    }

    public function archive(User $user): MentorProfile
    {
        return $this->move($user, 'mentorship.profile.archived', function (MentorProfile $profile) {
            if (in_array($profile->status, [MentorProfile::ARCHIVED, MentorProfile::HIDDEN], true)) {
                throw ValidationException::withMessages(['profile' => $profile->status === MentorProfile::ARCHIVED
                    ? 'Your profile is already archived.'
                    : 'Your profile is hidden by YTP moderation and cannot be archived until the review ends.']);
            }
            $profile->forceFill(['status' => MentorProfile::ARCHIVED, 'paused_reason' => null, 'discoverable' => false])->save();
        });
    }

    /** Losing the Mentor role pauses a published profile at once (M7_1_DESIGN §9.1). */
    public function pauseForRoleLoss(string $userId, ?User $actor): void
    {
        $profile = MentorProfile::where('user_id', $userId)->lockForUpdate()->first();
        if ($profile?->status !== MentorProfile::PUBLISHED) {
            return;
        }
        $profile->forceFill(['status' => MentorProfile::PAUSED, 'paused_reason' => 'role_removed'])->save();
        $this->audit->record('mentorship.profile.paused', $actor, $profile, ['status' => MentorProfile::PUBLISHED],
            ['status' => MentorProfile::PAUSED], ['reason' => 'role_removed', 'user_id' => $userId]);
    }

    /** What still stops publishing, in the words the screens show. @return list<string> */
    public function missing(User $user, ?MentorProfile $profile): array
    {
        $missing = [];
        if ($user->mentorship_adult_declared_at === null) {
            $missing[] = 'the adult declaration';
        }
        if (blank($profile?->headline)) {
            $missing[] = 'a headline';
        }
        if (blank($profile?->bio)) {
            $missing[] = 'a description of your experience';
        }
        if ($profile === null || ! $profile->topics()->exists()) {
            $missing[] = 'at least one mentoring topic';
        }
        if ($profile === null || ! $profile->languages()->exists()) {
            $missing[] = 'at least one language';
        }

        return $missing;
    }

    /** @param  callable(MentorProfile): void  $change */
    private function move(User $user, string $action, callable $change): MentorProfile
    {
        return DB::transaction(function () use ($user, $action, $change) {
            $profile = MentorProfile::where('user_id', $user->id)->lockForUpdate()->first();
            if ($profile === null) {
                throw ValidationException::withMessages(['profile' => 'Create your mentor profile first.']);
            }
            $before = $profile->status;
            $change($profile);
            $this->audit->record($action, $user, $profile, ['status' => $before], ['status' => $profile->status]);

            return $profile->fresh();
        });
    }

    /**
     * Ids that exist and are active, in the order given. Entries already on the profile may stay even if
     * the catalogue has since retired them.
     *
     * @param  class-string<Model>  $model
     * @param  array<int, string>  $ids
     * @param  list<string>  $current
     * @return list<string>
     */
    private function activeIds(string $model, array $ids, string $field, int $max, array $current): array
    {
        $ids = array_values(array_unique($ids));
        if (count($ids) > $max) {
            throw ValidationException::withMessages([$field => "Choose at most {$max}."]);
        }
        $found = $model::query()->whereKey($ids)->get(['id', 'status'])
            ->filter(fn ($row) => $row->status === 'active' || in_array($row->id, $current, true))->pluck('id')->all();
        if (count($found) !== count($ids)) {
            throw ValidationException::withMessages([$field => 'One of the entries chosen is not available. Reload the page and choose again.']);
        }

        return $ids;
    }

    /**
     * Weekly availability: no overlaps on a day, at least 30 minutes each, at most 14.
     *
     * @param  array<int, array{weekday: int, starts_at: string, ends_at: string}>  $rules
     * @return list<array{weekday: int, starts_at: string, ends_at: string}>
     */
    private function availability(array $rules): array
    {
        if (count($rules) > MentorProfile::MAX_AVAILABILITY_RULES) {
            throw ValidationException::withMessages(['availability' => 'Add at most '.MentorProfile::MAX_AVAILABILITY_RULES.' weekly times.']);
        }
        $minutes = fn (string $t) => ((int) substr($t, 0, 2)) * 60 + (int) substr($t, 3, 2);
        $byDay = [];
        foreach ($rules as $i => $rule) {
            $start = $minutes($rule['starts_at']);
            $end = $minutes($rule['ends_at']);
            if ($end - $start < 30) {
                throw ValidationException::withMessages(["availability.{$i}.ends_at" => 'Each time must end at least 30 minutes after it starts.']);
            }
            foreach ($byDay[$rule['weekday']] ?? [] as [$s, $e]) {
                if ($start < $e && $s < $end) {
                    throw ValidationException::withMessages(["availability.{$i}.starts_at" => 'Times on the same day must not overlap.']);
                }
            }
            $byDay[$rule['weekday']][] = [$start, $end];
        }

        return array_values(array_map(fn ($r) => ['weekday' => (int) $r['weekday'], 'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at']], $rules));
    }
}
