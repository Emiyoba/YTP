<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\TalentProject;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Project record (D-084). Partial PATCH (MergesStoredRecord). Dates are
 * optional and follow the Stage 3 rule (D-048); projects have no current
 * flag, so an end date cannot be in the future. The URL is https only and is
 * never fetched by the server.
 */
class SaveProjectRequest extends FormRequest
{
    use MergesStoredRecord;

    protected function editableFields(): array
    {
        return ['type', 'title', 'role', 'description', 'start_date', 'end_date', 'url'];
    }

    protected function recordModel(): string
    {
        return TalentProject::class;
    }

    protected function routeKey(): string
    {
        return 'project';
    }

    protected function textFields(): array
    {
        return ['title', 'role', 'description'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(TalentProject::TYPES)],
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'role' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'start_date' => ['nullable', 'string', 'regex:'.MonthDate::FORMAT],
            'end_date' => ['nullable', 'string', 'regex:'.MonthDate::FORMAT],
            // https only; the server never fetches it.
            'url' => ['nullable', 'string', 'max:2048', 'url:https', 'starts_with:https://'],
        ];
    }

    /** The Stage 3 date rule (D-048) for optional dates, relative to the current Lusaka month. */
    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->hasAny(['start_date', 'end_date'])) {
                return;
            }
            $start = MonthDate::parse($this->input('start_date'));
            $end = MonthDate::parse($this->input('end_date'));
            $now = MonthDate::thisMonth();

            if ($start !== null && $start->lt(MonthDate::parse(MonthDate::EARLIEST))) {
                $v->errors()->add('start_date', 'The start date cannot be before January 1950.');
            }
            if ($start !== null && $start->gt($now->copy()->addMonths(12))) {
                $v->errors()->add('start_date', 'The start date cannot be more than 12 months from now.');
            }
            if ($end !== null && $start === null) {
                $v->errors()->add('start_date', 'Add the start date when you give an end date.');
            }
            if ($end !== null && $start !== null && $end->lt($start)) {
                $v->errors()->add('end_date', 'The end date cannot be before the start date.');
            }
            if ($end !== null && $end->gt($now)) {
                $v->errors()->add('end_date', 'The end date cannot be in the future. Leave it empty for ongoing work.');
            }
        }];
    }

    /** @return array<string, mixed> Validated data with dates as first-of-month. */
    public function forSave(): array
    {
        $data = $this->validated();
        foreach (['start_date', 'end_date'] as $date) {
            $data[$date] = isset($data[$date]) ? MonthDate::parse($data[$date])->toDateString() : null;
        }
        foreach (['role', 'description', 'url'] as $optional) {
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
            'url.url' => 'Enter a full web address starting with https://',
            'url.starts_with' => 'Enter a full web address starting with https://',
        ];
    }
}
