<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\Country;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Rules\SelectableReference;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Education record (D-048). Create (POST) needs the required fields; update
 * (PATCH) is partial: omitted fields keep their stored values and the merged
 * result is validated as a whole (MergesStoredRecord). Verification fields,
 * user_id and position are never accepted (D-051).
 */
class SaveEducationRequest extends FormRequest
{
    use MergesStoredRecord;

    protected function editableFields(): array
    {
        return ['level', 'institution_name', 'qualification', 'field_of_study', 'country_id', 'location',
            'start_date', 'end_date', 'status', 'grade', 'description'];
    }

    protected function recordModel(): string
    {
        return TalentEducation::class;
    }

    protected function routeKey(): string
    {
        return 'education';
    }

    protected function textFields(): array
    {
        return ['institution_name', 'qualification', 'field_of_study', 'location', 'grade', 'description'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $current = $this->route('education') ? TalentEducation::where('user_id', $this->user()->id)->whereKey($this->route('education'))->value('country_id') : null;

        return [
            'level' => ['required', Rule::in(TalentEducation::LEVELS)],
            'institution_name' => ['required', 'string', 'min:2', 'max:150'],
            'qualification' => ['required', 'string', 'min:2', 'max:150'],
            'field_of_study' => ['nullable', 'string', 'max:120'],
            'country_id' => ['nullable', new SelectableReference(Country::class, array_filter([$current]))],
            'location' => ['nullable', 'string', 'max:100'],
            'start_date' => ['required', 'string', 'regex:'.MonthDate::FORMAT],
            'end_date' => ['nullable', 'string', 'regex:'.MonthDate::FORMAT],
            'status' => ['required', Rule::in(TalentEducation::STATUSES)],
            'grade' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** Status and date rules (D-048), relative to the current Lusaka month. */
    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->hasAny(['start_date', 'end_date', 'status'])) {
                return;
            }
            $start = MonthDate::parse($this->input('start_date'));
            $end = MonthDate::parse($this->input('end_date'));
            $status = $this->input('status');
            $now = MonthDate::thisMonth();

            if ($start->lt(MonthDate::parse(MonthDate::EARLIEST))) {
                $v->errors()->add('start_date', 'The start date cannot be before January 1950.');
            }
            if ($start->gt($now->copy()->addMonths(12))) {
                $v->errors()->add('start_date', 'The start date cannot be more than 12 months from now.');
            }
            if ($status !== 'in_progress' && $end === null) {
                $v->errors()->add('end_date', 'Add the end date. Only "Currently studying" can be left without one.');
            }
            if ($end !== null && $end->lt($start)) {
                $v->errors()->add('end_date', 'The end date cannot be before the start date.');
            }
            if ($end !== null && $status !== 'in_progress' && $end->gt($now)) {
                $v->errors()->add('end_date', 'The end date cannot be in the future unless you are currently studying.');
            }
        }];
    }

    /** @return array<string, mixed> Validated data with dates as first-of-month. */
    public function forSave(): array
    {
        $data = $this->validated();
        $data['start_date'] = MonthDate::parse($data['start_date'])->toDateString();
        $data['end_date'] = isset($data['end_date']) ? MonthDate::parse($data['end_date'])->toDateString() : null;

        foreach (['field_of_study', 'country_id', 'location', 'grade', 'description'] as $optional) {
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
