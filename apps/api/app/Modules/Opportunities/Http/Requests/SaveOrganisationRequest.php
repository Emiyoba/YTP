<?php

namespace App\Modules\Opportunities\Http\Requests;

use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Creates (POST: required fields) or updates (PATCH: only fields sent) an organisation (M3.1). */
class SaveOrganisationRequest extends FormRequest
{
    private const TEXT = ['name', 'description', 'town', 'website', 'contact_email', 'contact_phone'];

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (self::TEXT as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $clean[$field] = SaveTalentProfileRequest::plainText($this->input($field));
            }
        }
        if (isset($clean['contact_email'])) {
            $clean['contact_email'] = mb_strtolower($clean['contact_email']);
        }
        $this->merge($clean);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:2', 'max:150'],
            'type' => [$required, 'string', Rule::in(Organisation::TYPES)],
            'description' => ['nullable', 'string', 'max:3000'],
            'industry_id' => ['nullable', 'uuid', Rule::exists('industries', 'id')->where('status', 'active')],
            'province_id' => ['nullable', 'uuid', Rule::exists('provinces', 'id')->where('status', 'active')],
            'town' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'string', 'max:255', 'url:https', 'starts_with:https://'],
            'contact_email' => [$required, 'string', 'max:254', 'email:rfc'],
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()\-]{5,18}[0-9]$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'website.starts_with' => 'Enter a website address starting with https://',
            'website.url' => 'Enter a website address starting with https://',
            'contact_phone.regex' => 'Enter a phone number with digits only, for example +260 97 1234567.',
        ];
    }
}
