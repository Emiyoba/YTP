<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Certification (D-048). Create (POST) needs the required fields; update
 * (PATCH) is partial: omitted fields keep their stored values and the merged
 * result is validated as a whole (MergesStoredRecord). Verification fields,
 * user_id and position are never accepted (D-051).
 */
class SaveCertificationRequest extends FormRequest
{
    use MergesStoredRecord;

    protected function editableFields(): array
    {
        return ['name', 'issuer', 'issued_on', 'expires_on', 'credential_id', 'credential_url'];
    }

    protected function recordModel(): string
    {
        return TalentCertification::class;
    }

    protected function routeKey(): string
    {
        return 'certification';
    }

    protected function textFields(): array
    {
        return ['name', 'issuer', 'credential_id', 'credential_url'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'issuer' => ['required', 'string', 'min:2', 'max:150'],
            'issued_on' => ['nullable', 'string', 'regex:'.MonthDate::FORMAT],
            'expires_on' => ['nullable', 'string', 'regex:'.MonthDate::FORMAT],
            'credential_id' => ['nullable', 'string', 'max:100'],
            // https only; the server never fetches it.
            'credential_url' => ['nullable', 'string', 'max:2048', 'url:https', 'starts_with:https://'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->hasAny(['issued_on', 'expires_on'])) {
                return;
            }
            $issued = MonthDate::parse($this->input('issued_on'));
            $expires = MonthDate::parse($this->input('expires_on'));

            if ($issued !== null && $issued->lt(MonthDate::parse(MonthDate::EARLIEST))) {
                $v->errors()->add('issued_on', 'The issue date cannot be before January 1950.');
            }
            if ($issued !== null && $issued->gt(MonthDate::thisMonth())) {
                $v->errors()->add('issued_on', 'The issue date cannot be in the future.');
            }
            if ($issued !== null && $expires !== null && $expires->lt($issued)) {
                $v->errors()->add('expires_on', 'The expiry date cannot be before the issue date.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function forSave(): array
    {
        $data = $this->validated();
        foreach (['issued_on', 'expires_on'] as $date) {
            $data[$date] = isset($data[$date]) ? MonthDate::parse($data[$date])->toDateString() : null;
        }
        foreach (['credential_id', 'credential_url'] as $optional) {
            $data[$optional] ??= null;
        }

        return $data;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'issued_on.regex' => 'Use the format YYYY-MM for the issue date.',
            'expires_on.regex' => 'Use the format YYYY-MM for the expiry date.',
            'credential_url.url' => 'Enter a full web address starting with https://',
            'credential_url.starts_with' => 'Enter a full web address starting with https://',
        ];
    }
}
