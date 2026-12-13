<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorshipSetting as Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The monitoring thresholds (M7.9b, T15, D-202): nudge, flag and check-in days. Each change is audited. */
class MentorshipSettings
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, int> */
    public function all(): array
    {
        return collect(Setting::KEYS)->keys()->mapWithKeys(fn (string $k) => [$k => Setting::get($k)])->all();
    }

    /**
     * @param  array<string, int>  $values
     * @return array<string, int>
     */
    public function update(User $staff, array $values): array
    {
        $next = array_merge($this->all(), array_intersect_key(array_map('intval', $values), Setting::KEYS));
        if ($next['flag_days'] <= $next['nudge_days']) {
            throw ValidationException::withMessages(['flag_days' => 'Flag days must be more than nudge days.']);
        }
        $before = $this->all();
        DB::transaction(function () use ($next, $staff) {
            foreach ($next as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staff->id]);
            }
        });
        $changed = array_diff_assoc($next, $before);
        if ($changed !== []) {
            $this->audit->record('mentorship.settings.updated', $staff, null, before: array_intersect_key($before, $changed), after: $changed);
        }

        return $next;
    }
}
