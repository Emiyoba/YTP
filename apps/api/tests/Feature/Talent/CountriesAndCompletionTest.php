<?php

namespace Tests\Feature\Talent;

use App\Modules\Talent\Models\Country;
use App\Modules\Talent\Services\ProfileCompleteness;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Countries reference data (D-049) and the 8-item completion (D-050). */
class CountriesAndCompletionTest extends TalentTestCase
{
    public function test_countries_are_seeded_from_the_recorded_source_idempotently(): void
    {
        $file = json_decode(file_get_contents(base_path('database/data/countries.json')), true);
        $this->assertSame('https://unstats.un.org/unsd/methodology/m49/overview/', $file['url']);
        $this->assertSame('2026-11-28', $file['retrieved']);

        $this->seed(ReferenceDataSeeder::class);
        $this->assertSame(count($file['countries']), Country::count());
        $this->assertSame('Zambia', Country::where('iso_alpha2', 'ZM')->value('name'));
        $this->assertSame(0, Country::where('iso_alpha2', '!~', '^[A-Z]{2}$')->count());
    }

    public function test_countries_are_listed_by_name_with_their_codes(): void
    {
        $data = $this->actingAs($this->youth())->getJson('/api/v1/reference/countries')->assertOk()->json('data');
        $names = array_column($data, 'name');
        // Ordered by the database collation (accented names sort naturally).
        $this->assertSame(Country::where('status', 'active')->orderBy('name')->pluck('name')->all(), $names);
        $this->assertContains(['id' => Country::where('iso_alpha2', 'ZM')->value('id'), 'slug' => 'zm', 'name' => 'Zambia', 'iso_alpha2' => 'ZM'], $data);
    }

    public function test_codes_missing_from_the_source_are_retired_never_deleted(): void
    {
        $user = $this->youth();
        $this->actingAs($user)->postJson('/api/v1/me/talent/education', [
            'level' => 'masters', 'institution_name' => 'University of Nairobi', 'qualification' => 'MSc Economics',
            'country_id' => Country::where('iso_alpha2', 'KE')->value('id'),
            'start_date' => '2020-01', 'end_date' => '2022-01', 'status' => 'completed',
        ])->assertCreated();

        config(['reference.countries.status_overrides' => ['KE' => 'retired']]);
        $this->seed(ReferenceDataSeeder::class);
        $this->assertSame('retired', Country::where('iso_alpha2', 'KE')->value('status'));
        $this->getJson('/api/v1/me/talent/education')->assertJsonPath('data.0.country.active', false);

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('countries')->where('iso_alpha2', 'KE')->delete());
    }

    public function test_completion_has_eight_items_with_normal_rounding(): void
    {
        $user = $this->youth();
        $this->actingAs($user);

        $c = $this->getJson('/api/v1/me/talent/completeness')->json();
        $this->assertSame(8, $c['total']);
        $this->assertSame('education', $c['items'][7]['key']);
        $this->assertSame('/app/talent/profile/education', $c['items'][7]['href']);
        $this->assertStringContainsString('may change as new sections become available', $c['note']);
        $this->assertStringContainsString('not a rating of you or your employability', $c['note']);

        // Rounding: 1/8 = 12.5 -> 13 ; 7/8 = 87.5 -> 88 ; 8/8 = 100.
        $this->saveProfile($user, ['headline' => null, 'bio' => null, 'province_id' => null, 'town' => null, 'industries' => [], 'career_interests' => []])
            ->assertJsonPath('completeness.completed', 2)->assertJsonPath('completeness.percent', 25);
        $this->saveProfile($user)->assertJsonPath('completeness.percent', 88);
        $this->postJson('/api/v1/me/talent/education', [
            'level' => 'diploma', 'institution_name' => 'Evelyn Hone College', 'qualification' => 'Diploma',
            'start_date' => '2020-01', 'status' => 'in_progress',
        ])->assertCreated()->assertJsonPath('completeness.percent', 100);
    }

    public function test_one_of_eight_rounds_to_thirteen(): void
    {
        $user = $this->youth();
        $this->actingAs($user)->postJson('/api/v1/me/talent/education', [
            'level' => 'diploma', 'institution_name' => 'Evelyn Hone College', 'qualification' => 'Diploma',
            'start_date' => '2020-01', 'status' => 'in_progress',
        ])->assertCreated()->assertJsonPath('completeness.completed', 1)->assertJsonPath('completeness.percent', 13);

        $this->assertSame(13, app(ProfileCompleteness::class)->for(null, $user)['percent']);
    }
}
