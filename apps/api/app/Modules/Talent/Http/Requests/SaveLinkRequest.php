<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\TalentLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Profile link (D-084). Partial PATCH (MergesStoredRecord). The URL is https
 * only, validated server-side and never fetched.
 */
class SaveLinkRequest extends FormRequest
{
    use MergesStoredRecord;

    protected function editableFields(): array
    {
        return ['kind', 'label', 'url'];
    }

    protected function recordModel(): string
    {
        return TalentLink::class;
    }

    protected function routeKey(): string
    {
        return 'link';
    }

    protected function textFields(): array
    {
        return ['label'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(TalentLink::KINDS)],
            'label' => ['required', 'string', 'min:2', 'max:80'],
            // https only; the server never fetches it.
            'url' => ['required', 'string', 'max:2048', 'url:https', 'starts_with:https://'],
        ];
    }

    /** @return array<string, mixed> */
    public function forSave(): array
    {
        return $this->validated();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'url.url' => 'Enter a full web address starting with https://',
            'url.starts_with' => 'Enter a full web address starting with https://',
        ];
    }
}
