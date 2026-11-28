<?php

namespace Database\Seeders;

use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillAlias;
use App\Modules\Talent\Models\SkillCategory;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the starter skills catalogue from database/data/skills.json
 * (D-055, D-071, D-072). INSERT-ONLY and idempotent: rows that already exist
 * (by slug, or by normalised name/alias) are left exactly as they are, so
 * edits made by catalogue managers are never overwritten, and nothing is ever
 * deleted. The skills in the file are a draft for review by the designated
 * IAZ catalogue team before production seeding.
 */
class SkillCatalogueSeeder extends Seeder
{
    public const DATA_FILE = 'database/data/skills.json';

    public function run(): void
    {
        $data = json_decode((string) file_get_contents(base_path(self::DATA_FILE)), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            $categories = [];
            foreach ($data['categories'] as $position => $c) {
                $categories[$c['slug']] = SkillCategory::firstOrCreate(['slug' => $c['slug']], [
                    'name' => $c['name'],
                    'description' => $c['description'],
                    'status' => 'active',
                    'sort_order' => $position,
                ])->id;
            }

            foreach ($data['skills'] as $categorySlug => $skills) {
                foreach ($skills as [$slug, $name, $aliases]) {
                    $skill = Skill::where('slug', $slug)->first();
                    if ($skill === null) {
                        if ($this->termTaken(TermKey::of($name))) {
                            $this->command?->warn("Skipped skill {$slug}: its name is already in the catalogue.");

                            continue;
                        }
                        $skill = Skill::create([
                            'slug' => $slug,
                            'name' => $name,
                            'skill_category_id' => $categories[$categorySlug],
                            'skill_type' => $categorySlug === 'transferable' ? 'transferable' : 'technical',
                            'status' => Skill::ACTIVE,
                            'source' => 'iaz',
                        ]);
                    }

                    foreach ($aliases as $alias) {
                        if (! $this->termTaken(TermKey::of($alias))) {
                            SkillAlias::create(['skill_id' => $skill->id, 'alias' => $alias]);
                        }
                    }
                }
            }
        });
    }

    private function termTaken(string $key): bool
    {
        return Skill::where('name_key', $key)->exists() || SkillAlias::where('alias_key', $key)->exists();
    }
}
