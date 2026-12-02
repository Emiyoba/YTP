<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\TalentReferee;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A referee (D-096). Partial PATCH (MergesStoredRecord). At least one of phone or email. Every save
 * needs the youth's confirmation that the referee agreed to their details being shared.
 */
class SaveRefereeRequest extends FormRequest
{
    use MergesStoredRecord;

    protected function editableFields(): array
    {
        return ['full_name', 'job_title', 'organisation', 'relationship', 'phone', 'email'];
    }

    protected function recordModel(): string
    {
        return TalentReferee::class;
    }

    protected function routeKey(): string
    {
        return 'referee';
    }

    protected function textFields(): array
    {
        return ['full_name', 'job_title', 'organisation', 'relationship'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'relationship' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()\-]{5,18}[0-9]$/'],
            'email' => ['nullable', 'required_without:phone', 'string', 'max:254', 'email:rfc'],
            'permission' => ['accepted'],
        ];
    }

    /** @return array<string, mixed> */
    public function forSave(): array
    {
        $data = $this->safe()->except('permission');

        return $data + ['permission_confirmed_at' => now()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.required_without' => 'Add a phone number or an email address for this referee.',
            'email.required_without' => 'Add a phone number or an email address for this referee.',
            'phone.regex' => 'Enter a phone number with digits only, for example +260 97 1234567.',
            'permission.accepted' => 'Confirm that this person agreed to be your referee and to their details being shared.',
        ];
    }
}
