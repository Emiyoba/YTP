<?php

namespace Database\Seeders;

use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\ReferenceItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Syncs config/reference.php into the reference tables. Idempotent.
 * Never deletes: entries removed from the config are reported, not removed,
 * because user data may reference them (D-045). Retire them in the config.
 */
class ReferenceDataSeeder extends Seeder
{
    /** @var array<string, class-string<ReferenceItem>> */
    private const MAP = [
        'industries' => Industry::class,
        'provinces' => Province::class,
        'languages' => Language::class,
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::MAP as $key => $model) {
                $position = 0;
                foreach (config("reference.{$key}") as $slug => $entry) {
                    $model::updateOrCreate(['slug' => $slug], array_filter([
                        'name' => $entry['name'],
                        'status' => $entry['status'] ?? ReferenceItem::ACTIVE,
                        'sort_order' => $position++,
                        'alternative_names' => $entry['alternative_names'] ?? null,
                    ], fn ($v) => $v !== null));
                }

                $orphans = $model::whereNotIn('slug', array_keys(config("reference.{$key}")))->pluck('slug');
                if ($orphans->isNotEmpty() && $this->command) {
                    $this->command->warn("{$key} in the database but not in config/reference.php (kept): ".$orphans->implode(', '));
                }
            }
        });
    }
}
