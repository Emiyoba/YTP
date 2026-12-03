<?php

namespace App\Modules\Opportunities\Http\Requests;

use App\Modules\Opportunities\Models\Posting;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\TalentEducation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Creates (POST: type and title required) or updates (PATCH: only fields sent) a posting (M3.3).
 * Drafts may be incomplete; completeness is checked when publishing. All text is plain text.
 * `closing_date` (a date) becomes `closes_at`: the end of that day in Lusaka.
 */
class SavePostingRequest extends FormRequest
{
    private const TEXT = ['title', 'description', 'responsibilities', 'requirements', 'town', 'supervisor_role', 'learning_objectives'];

    public const TIMEZONE = 'Africa/Lusaka';

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (self::TEXT as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $clean[$field] = SaveTalentProfileRequest::plainText($this->input($field));
            }
        }
        if (is_array($this->input('questions'))) {
            $clean['questions'] = array_values(array_filter(array_map(
                fn ($q) => is_string($q) ? SaveTalentProfileRequest::plainText($q) : $q,
                $this->input('questions'),
            ), fn ($q) => $q !== null));
        }
        if (is_array($this->input('skills'))) {
            $clean['skills'] = array_values(array_map(fn ($s) => is_array($s) && isset($s['custom_name']) && is_string($s['custom_name'])
                ? ['custom_name' => SaveTalentProfileRequest::plainText($s['custom_name'])] + $s : $s, $this->input('skills')));
        }
        $this->merge($clean);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';
        $today = Carbon::now(self::TIMEZONE)->startOfDay();

        return [
            'type' => [$required, Rule::in(Posting::TYPES)],
            'title' => [$required, 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:8000'],
            'responsibilities' => ['nullable', 'string', 'max:4000'],
            'requirements' => ['nullable', 'string', 'max:4000'],
            'education_level' => ['nullable', Rule::in(TalentEducation::LEVELS)],
            'experience_level' => ['nullable', Rule::in(Posting::EXPERIENCE_LEVELS)],
            'province_id' => ['nullable', 'uuid', Rule::exists('provinces', 'id')->where('status', 'active')],
            'town' => ['nullable', 'string', 'max:100'],
            'work_arrangement' => ['nullable', Rule::in(Posting::WORK_ARRANGEMENTS)],
            'employment_type' => ['nullable', Rule::in(Posting::EMPLOYMENT_TYPES)],
            'openings' => ['nullable', 'integer', 'min:1', 'max:100'],
            'opens_on' => ['nullable', 'date_format:Y-m-d'],
            'closing_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(),
                'before_or_equal:'.$today->copy()->addDays(Posting::MAX_DAYS_OPEN)->toDateString()],
            'questions' => ['sometimes', 'array', 'max:'.Posting::MAX_QUESTIONS],
            'questions.*' => ['string', 'min:3', 'max:200'],
            'pay_min' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'pay_max' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'pay_period' => ['nullable', Rule::in(Posting::PAY_PERIODS)],
            'duration_weeks' => ['nullable', 'integer', 'min:1', 'max:104'],
            'is_paid' => ['nullable', 'boolean'],
            'supervisor_role' => ['nullable', 'string', 'max:150'],
            'learning_objectives' => ['nullable', 'string', 'max:3000'],
            'counts_as_attachment' => ['nullable', 'boolean'],
            'skills' => ['sometimes', 'array', 'max:'.Posting::MAX_SKILLS],
            'skills.*.skill_id' => ['nullable', 'uuid', 'required_without:skills.*.custom_name', Rule::exists('skills', 'id')->where('status', 'active')],
            'skills.*.custom_name' => ['nullable', 'string', 'min:2', 'max:80', 'required_without:skills.*.skill_id'],
        ];
    }

    /**
     * The validated data in model terms (closing date → closes_at).
     *
     * @return array<string, mixed>
     */
    public function modelData(): array
    {
        $data = $this->validated();
        if (array_key_exists('closing_date', $data)) {
            $data['closes_at'] = $data['closing_date'] === null ? null
                : Carbon::parse($data['closing_date'], self::TIMEZONE)->endOfDay()->utc();
            unset($data['closing_date']);
        }

        return $data;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'closing_date.after_or_equal' => 'The closing date cannot be in the past.',
            'closing_date.before_or_equal' => 'The closing date can be at most '.Posting::MAX_DAYS_OPEN.' days ahead.',
            'questions.max' => 'Ask at most '.Posting::MAX_QUESTIONS.' questions.',
            'skills.max' => 'List at most '.Posting::MAX_SKILLS.' skills.',
        ];
    }
}
