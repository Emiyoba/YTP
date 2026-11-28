<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add (POST) or partially update (PATCH) a skill on the user's own profile
 * (D-057, D-064, D-054). A catalogue skill or the user's own wording, usable
 * immediately: nothing here waits for IAZ. On PATCH another user's record is
 * 404 before validation (no existence leak). Linking a custom entry to its
 * catalogue match, or a retired skill to its replacement, happens only when
 * the user asks for it.
 */
class SaveTalentSkillRequest extends FormRequest
{
    private ?TalentSkill $record = null;

    protected function prepareForValidation(): void
    {
        if ($this->has('custom_name') && is_string($this->input('custom_name'))) {
            $this->merge(['custom_name' => SaveTalentProfileRequest::plainText($this->input('custom_name'))]);
        }

        if ($id = $this->route('skill')) {
            $this->record = TalentSkill::where('user_id', $this->user()->id)->whereKey($id)->first();
            abort_if($this->record === null, 404);
        }
    }

    public function record(): ?TalentSkill
    {
        return $this->record;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->record === null) {
            return [
                'skill_id' => ['nullable', 'required_without:custom_name', 'prohibits:custom_name', 'uuid'],
                'custom_name' => ['nullable', 'required_without:skill_id', 'string', 'min:2', 'max:80'],
                'proficiency' => ['required', Rule::in(TalentSkill::PROFICIENCIES)],
                'experience' => ['nullable', Rule::in(TalentSkill::EXPERIENCE)],
                'is_top' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'skill_id' => ['sometimes', 'required', 'uuid', 'prohibits:custom_name'],
            'custom_name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'proficiency' => ['sometimes', 'required', Rule::in(TalentSkill::PROFICIENCIES)],
            'experience' => ['sometimes', 'nullable', Rule::in(TalentSkill::EXPERIENCE)],
            'is_top' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $userId = $this->user()->id;
            $mine = TalentSkill::where('user_id', $userId)->when($this->record, fn ($q) => $q->whereKeyNot($this->record->id));

            if ($this->filled('custom_name')) {
                if ($this->record?->skill_id !== null) {
                    $v->errors()->add('custom_name', 'A catalogue skill cannot be renamed. Remove it and add your own wording instead.');

                    return;
                }
                $key = TermKey::of($this->input('custom_name'));
                if (mb_strlen($key) < 1) {
                    $v->errors()->add('custom_name', 'Enter the name of the skill.');
                } elseif ((clone $mine)->where('custom_key', $key)->exists()) {
                    $v->errors()->add('custom_name', 'You have already added this skill.');
                }
            }

            if ($this->filled('skill_id')) {
                $skill = Skill::find($this->input('skill_id'));
                if ($this->record === null) {
                    if ($skill === null || ! $skill->isActive()) {
                        $v->errors()->add('skill_id', 'This skill is not available. You can add it in your own words instead.');
                    }
                } elseif (! $this->linkAllowed($skill)) {
                    $v->errors()->add('skill_id', 'This entry can only be linked to its matching catalogue skill.');
                }
                if ($skill !== null && (clone $mine)->where('skill_id', $skill->id)->exists()) {
                    $v->errors()->add('skill_id', 'You have already added this skill.');
                }
            }

            $becomingTop = $this->boolean('is_top') && ! ($this->record?->is_top ?? false);
            if ($becomingTop && (clone $mine)->where('is_top', true)->count() >= TalentSkill::MAX_TOP) {
                $v->errors()->add('is_top', 'You can mark up to '.TalentSkill::MAX_TOP.' top skills. Unmark one first.');
            }
        }];
    }

    /** Link: a custom entry to the active skill matching its wording, or a retired skill to its replacement. */
    private function linkAllowed(?Skill $target): bool
    {
        if ($target === null || ! $target->isActive() || $this->record === null) {
            return false;
        }
        if ($this->record->skill_id === null) {
            return Skill::activeMatching((string) $this->record->custom_key)?->id === $target->id;
        }
        $current = $this->record->skill;

        return $current !== null && ! $current->isActive() && $current->replaced_by_skill_id === $target->id;
    }

    public function isLink(): bool
    {
        return $this->record !== null && $this->filled('skill_id');
    }

    /** @return array<string, mixed> */
    public function forSave(): array
    {
        $data = $this->validated();
        if ($this->record === null) {
            $data += ['skill_id' => null, 'custom_name' => null, 'experience' => null, 'is_top' => false];
        }
        if ($this->isLink()) {
            $data['custom_name'] = null;
        }

        return $data;
    }
}
