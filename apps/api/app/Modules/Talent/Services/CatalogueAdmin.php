<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillAlias;
use App\Modules\Talent\Models\SkillCategory;
use App\Modules\Talent\Moderation\Services\ContentRestrictions;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Catalogue maintenance for holders of skills.catalogue.manage (D-056,
 * D-071): categories, skills, aliases and retired-skill replacements.
 * Never reads or changes a user's profile entry. Every action is audited
 * with record ids and field names only.
 */
class CatalogueAdmin
{
    public const NEUTRAL_REFUSAL = "This name can't be used in the catalogue. Choose a different name.";

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, description: string} $data */
    public function createCategory(User $actor, array $data): SkillCategory
    {
        $category = SkillCategory::create([
            'slug' => $this->uniqueSlug(SkillCategory::class, $data['name']),
            'name' => $data['name'],
            'description' => $data['description'],
            'status' => 'active',
            'sort_order' => (int) SkillCategory::max('sort_order') + 1,
        ]);
        $this->audit->record('catalogue.category_created', $actor, $category, metadata: ['category_id' => $category->id]);

        return $category;
    }

    /** @param array<string, mixed> $data */
    public function updateCategory(User $actor, SkillCategory $category, array $data): SkillCategory
    {
        $category->fill($data);
        $fields = array_keys($category->getDirty());
        if ($fields !== []) {
            $category->save();
            $this->audit->record('catalogue.category_updated', $actor, $category, metadata: ['category_id' => $category->id, 'fields' => $fields]);
        }

        return $category;
    }

    /** @param array<string, mixed> $data */
    public function createSkill(User $actor, array $data, string $source = 'iaz'): Skill
    {
        $this->assertTermFree(TermKey::of($data['name']), 'name');

        return $this->unique('name', function () use ($actor, $data, $source) {
            $skill = Skill::create([
                'slug' => $this->uniqueSlug(Skill::class, $data['name']),
                'name' => $data['name'],
                'skill_category_id' => $data['skill_category_id'],
                'skill_type' => $data['skill_type'],
                'description' => $data['description'] ?? null,
                'status' => Skill::ACTIVE,
                'source' => $source,
            ]);
            $skill->forceFill(['created_by' => $actor->id])->save();
            $this->audit->record('catalogue.skill_created', $actor, $skill, metadata: ['skill_id' => $skill->id, 'source' => $source]);

            return $skill;
        });
    }

    /**
     * Edit a skill. Retiring may name an active replacement ("duplicate of");
     * leaving the retired status clears it. Profiles keep their entries.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSkill(User $actor, Skill $skill, array $data): Skill
    {
        if (array_key_exists('name', $data) && TermKey::of($data['name']) !== $skill->name_key) {
            $this->assertTermFree(TermKey::of($data['name']), 'name', $skill->id);
        }

        $status = $data['status'] ?? $skill->status;
        // Reactivating a skill whose name or alias matches an active restriction is refused (rule 9).
        if ($status === Skill::ACTIVE && ! $skill->isActive()) {
            $keys = [TermKey::of($data['name'] ?? $skill->name), ...$skill->aliases()->pluck('alias_key')->all()];
            foreach ($keys as $key) {
                if (ContentRestrictions::skillWordingRestricted($key)) {
                    throw ValidationException::withMessages(['status' => self::NEUTRAL_REFUSAL]);
                }
            }
        }
        if ($status !== 'retired') {
            $data['replaced_by_skill_id'] = null;
        } elseif (array_key_exists('replaced_by_skill_id', $data) && $data['replaced_by_skill_id'] !== null) {
            $target = Skill::find($data['replaced_by_skill_id']);
            if ($target === null || $target->id === $skill->id || ! $target->isActive()) {
                throw ValidationException::withMessages(['replaced_by_skill_id' => 'Choose a different, active skill as the replacement.']);
            }
        }

        return $this->unique('name', function () use ($actor, $skill, $data) {
            $before = $skill->status;
            $skill->fill($data);
            $fields = array_values(array_diff(array_keys($skill->getDirty()), ['name_key']));
            if ($fields === []) {
                return $skill;
            }
            $skill->save();
            $this->audit->record('catalogue.skill_updated', $actor, $skill, metadata: ['skill_id' => $skill->id, 'fields' => $fields]);
            if ($before !== $skill->status) {
                $this->audit->record('catalogue.skill_status_changed', $actor, $skill, metadata: [
                    'skill_id' => $skill->id, 'from' => $before, 'to' => $skill->status, 'replaced_by_skill_id' => $skill->replaced_by_skill_id,
                ]);
            }

            return $skill;
        });
    }

    public function addAlias(User $actor, Skill $skill, string $alias): SkillAlias
    {
        $this->assertTermFree(TermKey::of($alias), 'alias');

        return $this->unique('alias', function () use ($actor, $skill, $alias) {
            $created = SkillAlias::create(['skill_id' => $skill->id, 'alias' => $alias]);
            $this->audit->record('catalogue.alias_added', $actor, $skill, metadata: ['skill_id' => $skill->id, 'alias_id' => $created->id]);

            return $created;
        });
    }

    public function removeAlias(User $actor, Skill $skill, SkillAlias $alias): void
    {
        $id = $alias->id;
        $alias->delete();
        $this->audit->record('catalogue.alias_removed', $actor, $skill, metadata: ['skill_id' => $skill->id, 'alias_id' => $id]);
    }

    /** A normalised term may identify at most one skill (names and aliases together). */
    public function assertTermFree(string $key, string $field, ?string $exceptSkillId = null): void
    {
        if (mb_strlen($key) < 1) {
            throw ValidationException::withMessages([$field => 'Enter a name with at least one letter or number.']);
        }
        // Checkpoint 4.3 rule 9: never reveal usage, users or moderation details.
        if (ContentRestrictions::skillWordingRestricted($key)) {
            throw ValidationException::withMessages([$field => self::NEUTRAL_REFUSAL]);
        }
        $skill = Skill::where('name_key', $key)->when($exceptSkillId, fn ($q) => $q->whereKeyNot($exceptSkillId))->first();
        $alias = SkillAlias::with('skill')->where('alias_key', $key)->first();
        if ($skill !== null || $alias !== null) {
            $owner = $skill?->name ?? $alias?->skill?->name;
            throw ValidationException::withMessages([$field => "This is already in the catalogue ({$owner}). Use an alias or a different name."]);
        }
    }

    /** @param class-string<SkillCategory|Skill> $model */
    private function uniqueSlug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $base = Str::limit($base, 70, '');
        $slug = $base;
        for ($i = 2; $model::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function unique(string $field, callable $write): mixed
    {
        try {
            return DB::transaction($write);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => 'This is already in the catalogue.']);
        }
    }
}
