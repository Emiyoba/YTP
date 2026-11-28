<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Registration (D-030):
 *  - account_types:   roles granted immediately (self_registrable: youth, client)
 *  - requested_roles: roles applied for (requestable: employer, mentor,
 *                     training_partner). They become pending requests and grant
 *                     nothing until an IAZ administrator approves them.
 * At least one of the two must be given. Staff roles are never accepted.
 */
class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'account_types' => ['array', 'max:2', 'required_without:requested_roles'],
            'account_types.*' => ['required', 'string', 'distinct', Rule::in(
                Role::where('self_registrable', true)->pluck('slug')->all(),
            )],
            'requested_roles' => ['array', 'max:3', 'required_without:account_types'],
            'requested_roles.*' => ['required', 'string', 'distinct', Rule::in(
                Role::where('requestable', true)->pluck('slug')->all(),
            )],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'account_types.required_without' => 'Choose at least one account type.',
            'requested_roles.required_without' => 'Choose at least one account type.',
            'account_types.*.in' => 'That account type cannot be chosen at registration. Employer, Mentor and Training Partner accounts must be requested.',
            'requested_roles.*.in' => 'That role cannot be requested.',
        ];
    }
}
