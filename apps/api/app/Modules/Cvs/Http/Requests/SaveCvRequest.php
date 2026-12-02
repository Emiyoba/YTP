<?php

namespace App\Modules\Cvs\Http\Requests;

use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Support\CvLabels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Creating a built CV (title, template) or changing its title, template and draft (D-094). */
class SaveCvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:80', 'regex:/\S/'],
            'template' => [$required, Rule::in(Cv::TEMPLATES)],
            'draft' => $creating ? ['prohibited'] : ['sometimes', 'array'],
            'draft.contact' => ['required_with:draft', 'array'],
            'draft.contact.show_email' => ['required_with:draft', 'boolean'],
            'draft.contact.show_location' => ['required_with:draft', 'boolean'],
            'draft.contact.phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()\-]{5,18}[0-9]$/'],
            'draft.references_on_request' => ['sometimes', 'boolean'],
            'draft.headline' => ['nullable', 'string', 'max:120'],
            'draft.summary' => ['nullable', 'string', 'max:2000'],
            'draft.sections' => ['required_with:draft', 'array', 'max:'.count(CvLabels::SECTIONS)],
            'draft.sections.*.key' => ['required', 'distinct', Rule::in(array_keys(CvLabels::SECTIONS))],
            'draft.sections.*.include' => ['required', 'boolean'],
            'draft.sections.*.exclude' => ['present', 'array', 'max:100'],
            'draft.sections.*.exclude.*' => ['uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.regex' => 'Give the CV a title.',
            'draft.contact.phone.regex' => 'Enter a phone number with digits only, for example +260 97 1234567.',
        ];
    }
}
