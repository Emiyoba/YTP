<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Experience record (D-084). Create (POST) needs the required fields; update
 * (PATCH) is partial (MergesStoredRecord). Dates follow the Stage 3 rule
 * (D-048) with `is_current` in place of "Currently studying". Verification
 * fields, user_id and position are never accepted (D-051).
 */
class SaveExperienceRequest extends FormRequest
{
    use MergesStoredRecord;

    protected function editableFields(): array
    {
        return ['type', 'title', 'organisation', 'location', 'start_date', 'end_date', 'is_current', 'description'];
    }

    protected function recordModel(): string
    {
        return TalentExperience::class;
    }

    protected function routeKey(): string
    {
        return 'experience';
    }

    protected function textFields(): array
    {
        return ['title', 'organisation', 'location', 'description'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(TalentExperience::TYPES)],
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'organisation' => ['required', 'string', 'min:2', 'max:150'],
            'location' => ['nullable', 'string', 'max:100'],
            'start_date' => ['required', 'string', 'regex:'.MonthDate::FORMAT],
            'end_date' => ['nullable', 'string', 'regex:'.MonthDate::FORMAT],
            'is_current' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** The Stage 3 date rule (D-048), relative to the current Lusaka month. */
    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->hasAny(['start_date', 'end_date', 'is_current'])) {
                return;
            }
            $start = MonthDate::parse($this->input('start_date'));
            $end = MonthDate::parse($this->input('end_date'));
            $current = $this->boolean('is_current');
            $now = MonthDate::thisMonth();

            if ($start->lt(MonthDate::parse(MonthDate::EARLIEST))) {
                $v->errors()->add('start_date', 'The start date cannot be before January 1950.');
            }
            if ($start->gt($now->copy()->addMonths(12))) {
                $v->errors()->add('start_date', 'The start date cannot be more than 12 months from now.');
            }
            if (! $current && $end === null) {
                $v->errors()->add('end_date', 'Add the end date. Only a current role can be left without one.');
            }
            if ($end !== null && $end->lt($start)) {
                $v->errors()->add('end_date', 'The end date cannot be before the start date.');
            }
            if ($end !== null && ! $current && $end->gt($now)) {
                $v->errors()->add('end_date', 'The end date cannot be in the future unless this is your current role.');
            }
        }];
    }

    /** @return array<string, mixed> Validated data with dates as first-of-month. */
    public function forSave(): array
    {
        $data = $this->validated();
        $data['is_current'] = $this->boolean('is_current');
        $data['start_date'] = MonthDate::parse($data['start_date'])->toDateString();
        $data['end_date'] = isset($data['end_date']) ? MonthDate::parse($data['end_date'])->toDateString() : null;

        foreach (['location', 'description'] as $optional) {
            $data[$optional] ??= null;
        }

        return $data;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start_date.regex' => 'Use the format YYYY-MM for the start date.',
            'end_date.regex' => 'Use the format YYYY-MM for the end date.',
        ];
    }
}
