<?php

namespace Tests\Feature\Talent;

use App\Modules\Talent\Models\District;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Province;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ReferenceDataTest extends TalentTestCase
{
    public function test_seeded_catalogues_match_the_approved_lists_and_reseeding_is_idempotent(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->seed(ReferenceDataSeeder::class);

        $this->assertSame(19, Industry::count());
        $this->assertSame(10, Province::count());
        $this->assertSame(12, Language::count());
        $this->assertSame(0, District::count(), 'Districts are imported only from an approved official dataset');
        $this->assertEqualsCanonicalizing(
            ['Central', 'Copperbelt', 'Eastern', 'Luapula', 'Lusaka', 'Muchinga', 'Northern', 'North-Western', 'Southern', 'Western'],
            Province::pluck('name')->all(),
        );
    }

    public function test_nyanja_is_shown_as_nyanja_with_chewa_as_an_alternative_name(): void
    {
        $this->actingAs($this->youth())->getJson('/api/v1/reference/languages')->assertOk()
            ->assertJsonFragment(['slug' => 'nyanja', 'name' => 'Nyanja', 'alternative_names' => ['Chewa']]);
    }

    public function test_reference_endpoints_list_active_entries_only_and_need_sign_in(): void
    {
        $this->getJson('/api/v1/reference/industries')->assertUnauthorized();

        Industry::where('slug', 'sports')->update(['status' => 'retired']);
        Province::where('slug', 'western')->update(['status' => 'inactive']);

        $this->actingAs($this->youth());
        $industries = $this->getJson('/api/v1/reference/industries')->assertOk()->json('data');
        $this->assertCount(18, $industries);
        $this->assertNotContains('sports', array_column($industries, 'slug'));
        $this->assertNotContains('western', array_column($this->getJson('/api/v1/reference/provinces')->json('data'), 'slug'));
    }

    public function test_reseeding_never_changes_slugs_or_ids_and_keeps_entries_removed_from_config(): void
    {
        $id = Industry::where('slug', 'ict')->value('id');
        config(['reference.industries' => collect(config('reference.industries'))->except('legal')->all()]);
        $this->seed(ReferenceDataSeeder::class);

        $this->assertSame($id, Industry::where('slug', 'ict')->value('id'));
        $this->assertTrue(Industry::where('slug', 'legal')->exists(), 'Entries are retired, never deleted');
    }

    public function test_referenced_entries_cannot_be_deleted(): void
    {
        $this->saveProfile($this->youth())->assertCreated();
        $health = Industry::where('slug', 'health')->first();

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('industries')->where('id', $health->id)->delete());
    }

    public function test_status_values_are_limited_to_active_inactive_and_retired(): void
    {
        $this->expectException(QueryException::class);
        DB::table('industries')->where('slug', 'ict')->update(['status' => 'deleted']);
    }
}
