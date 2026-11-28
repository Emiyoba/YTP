<?php

namespace Database\Seeders;

use App\Modules\Talent\Models\Country;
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

            $this->syncCountries();
        });
    }

    /**
     * Countries come from the recorded source file (D-049). Codes no longer in
     * the file are retired, never deleted (they may be referenced, D-045).
     */
    private function syncCountries(): void
    {
        $file = json_decode((string) file_get_contents(base_path(config('reference.countries.data_file'))), true, flags: JSON_THROW_ON_ERROR);
        $overrides = config('reference.countries.status_overrides', []);
        $codes = [];

        foreach ($file['countries'] as $position => $entry) {
            $code = strtoupper($entry['alpha2']);
            $codes[] = $code;
            Country::updateOrCreate(['iso_alpha2' => $code], [
                'slug' => strtolower($code),
                'name' => $entry['name'],
                'status' => $overrides[$code] ?? ReferenceItem::ACTIVE,
                'sort_order' => $position,
            ]);
        }

        Country::whereNotIn('iso_alpha2', $codes)->where('status', '!=', 'retired')->update(['status' => 'retired']);
    }
}
