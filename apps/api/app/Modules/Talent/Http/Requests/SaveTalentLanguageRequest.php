<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Rules\SelectableReference;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add (POST) or partially update (PATCH) a language on the user's own profile
 * (D-058, D-065, D-069). A reference language or the user's own wording,
 * usable immediately. Spoken or signed. On PATCH another user's record is 404
 * before validation. A custom entry may be linked to the matching reference
 * language only when the user asks.
 */
class SaveTalentLanguageRequest extends FormRequest
{
    private ?TalentLanguage $record = null;

    protected function prepareForValidation(): void
    {
        if ($this->has('custom_name') && is_string($this->input('custom_name'))) {
            $this->merge(['custom_name' => SaveTalentProfileRequest::plainText($this->input('custom_name'))]);
        }

        if ($id = $this->route('language')) {
            $this->record = TalentLanguage::where('user_id', $this->user()->id)->whereKey($id)->first();
            abort_if($this->record === null, 404);
        }
    }

    public function record(): ?TalentLanguage
    {
        return $this->record;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->record === null) {
            return [
                'language_id' => ['nullable', 'required_without:custom_name', 'prohibits:custom_name', new SelectableReference(Language::class)],
                'custom_name' => ['nullable', 'required_without:language_id', 'string', 'min:2', 'max:60'],
                'mode' => ['sometimes', Rule::in(TalentLanguage::MODES)],
                'level' => ['required', Rule::in(TalentLanguage::LEVELS)],
                'written' => ['required', Rule::in(TalentLanguage::WRITTEN)],
                'is_first_language' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'language_id' => ['sometimes', 'required', 'uuid', 'prohibits:custom_name'],
            'custom_name' => ['sometimes', 'required', 'string', 'min:2', 'max:60'],
            'mode' => ['sometimes', 'required', Rule::in(TalentLanguage::MODES)],
            'level' => ['sometimes', 'required', Rule::in(TalentLanguage::LEVELS)],
            'written' => ['sometimes', 'required', Rule::in(TalentLanguage::WRITTEN)],
            'is_first_language' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $mine = TalentLanguage::where('user_id', $this->user()->id)->when($this->record, fn ($q) => $q->whereKeyNot($this->record->id));

            if ($this->filled('custom_name')) {
                if ($this->record?->language_id !== null) {
                    $v->errors()->add('custom_name', 'A listed language cannot be renamed. Remove it and add your own wording instead.');

                    return;
                }
                $key = TermKey::of($this->input('custom_name'));
                if (mb_strlen($key) < 1) {
                    $v->errors()->add('custom_name', 'Enter the name of the language.');
                } elseif ((clone $mine)->where('custom_key', $key)->exists()) {
                    $v->errors()->add('custom_name', 'You have already added this language.');
                }
            }

            if ($this->filled('language_id')) {
                if ($this->record !== null) {
                    $match = $this->record->language_id === null ? TalentLanguage::referenceMatching((string) $this->record->custom_key) : null;
                    if ($match?->id !== $this->input('language_id')) {
                        $v->errors()->add('language_id', 'This entry can only be linked to its matching listed language.');
                    }
                }
                if ((clone $mine)->where('language_id', $this->input('language_id'))->exists()) {
                    $v->errors()->add('language_id', 'You have already added this language.');
                }
            }
        }];
    }

    public function isLink(): bool
    {
        return $this->record !== null && $this->filled('language_id');
    }

    /** @return array<string, mixed> */
    public function forSave(): array
    {
        $data = $this->validated();
        if ($this->record === null) {
            $data += ['language_id' => null, 'custom_name' => null, 'mode' => 'spoken', 'is_first_language' => false];
        }
        if ($this->isLink()) {
            $data['custom_name'] = null;
        }

        return $data;
    }
}
