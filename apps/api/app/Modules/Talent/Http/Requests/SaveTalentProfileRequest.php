<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Rules\SelectableReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Personal profile (M2 Stage 2). Only category and availability are required,
 * so incomplete profiles can be saved and finished later. `visibility` and
 * `user_id` are not accepted here (privacy endpoint only, D-040).
 */
class SaveTalentProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $clean = fn ($v) => is_string($v) ? self::plainText($v) : $v;

        $this->merge([
            'headline' => $clean($this->input('headline')),
            'bio' => $clean($this->input('bio')),
            'town' => $clean($this->input('town')),
            'availability_note' => $clean($this->input('availability_note')),
            'career_interests' => is_array($this->input('career_interests'))
                ? array_values(array_map(fn ($v) => is_string($v) ? self::plainText($v) : $v, $this->input('career_interests')))
                : $this->input('career_interests'),
        ]);
    }

    /** Trim, normalise line breaks and drop control characters (keeps newlines and tabs). */
    public static function plainText(string $value): ?string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '';
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var ?TalentProfile $current */
        $current = TalentProfile::with('industries')->where('user_id', $this->user()->id)->first();

        return [
            'category' => ['required', Rule::in(TalentProfile::CATEGORIES)],
            'headline' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'province_id' => ['nullable', new SelectableReference(Province::class, array_filter([$current?->province_id]))],
            'town' => ['nullable', 'string', 'max:100'],
            'availability' => ['required', Rule::in(TalentProfile::AVAILABILITY)],
            'availability_note' => ['nullable', 'string', 'max:200'],
            'open_to' => ['nullable', 'array'],
            'open_to.*' => ['string', 'distinct', Rule::in(TalentProfile::OPEN_TO)],
            'industries' => ['nullable', 'array', 'max:5'],
            'industries.*' => ['distinct', new SelectableReference(Industry::class, $current?->industries->pluck('id')->all() ?? [])],
            'career_interests' => ['nullable', 'array', 'max:10'],
            'career_interests.*' => ['required', 'string', 'min:2', 'max:80', 'distinct:ignore_case'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'category.required' => 'Choose your career stage.',
            'availability.required' => 'Tell us when you are available.',
            'industries.max' => 'Choose up to 5 industries.',
            'career_interests.max' => 'Add up to 10 career interests.',
            'career_interests.*.distinct' => 'Each career interest can only be added once.',
        ];
    }
}
