<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\SavedOpportunity;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\Skill;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.4 (D-102 item D4, D-106, M3_PLAN §M3.4): public discovery. Anyone browses published postings
 * and verified organisations' pages; closed postings stay viewable for 30 days; young people save
 * opportunities privately.
 */
class DiscoveryTest extends DocumentsTestCase
{
    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => 'application/json'];

    private User $owner;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRoles('employer')->create();
        $this->org = $this->organisation('Copperbelt Solar Ltd');
    }

    private function organisation(string $name, bool $verified = true, array $extra = []): string
    {
        $id = $this->actingAs($this->owner)->postJson('/api/v1/employer/organisations', $extra + ['name' => $name, 'type' => 'company', 'contact_email' => 'hiring@solar.example'])
            ->assertCreated()->json('data.id');
        if ($verified) {
            DB::table('organisations')->where('id', $id)->update(['verification_status' => 'pending']);
            DB::table('organisations')->where('id', $id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        }

        return $id;
    }

    /** A published posting created through the API. */
    private function posting(array $overrides = [], ?string $org = null, bool $publish = true): string
    {
        $org ??= $this->org;
        $id = $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$org}/postings", array_replace([
            'type' => 'job', 'title' => 'Solar installation technician',
            'description' => 'Install and maintain solar systems for schools and clinics.',
            'responsibilities' => 'Install panels.', 'requirements' => 'A trade certificate.',
            'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'), 'town' => 'Kitwe',
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 2,
            'closing_date' => now('Africa/Lusaka')->addDays(30)->toDateString(), 'pay_min' => 6000, 'pay_period' => 'month',
        ], $overrides))->assertCreated()->json('data.id');
        if ($publish) {
            $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();
        }

        return $id;
    }

    private function search(array $query = []): array
    {
        return $this->getJson('/api/v1/opportunities?'.http_build_query($query), self::SPA)->assertOk()->json('data');
    }

    public function test_anyone_browses_published_postings_and_never_sees_drafts_or_the_creator(): void
    {
        $published = $this->posting();
        $draft = $this->posting(['title' => 'Draft only posting'], publish: false);

        $results = $this->search();
        $this->assertSame([$published], array_column($results, 'id'));
        $card = $results[0];
        $this->assertSame(['open', 'Copperbelt Solar Ltd', 'Copperbelt', 'Kitwe'], [$card['status'], $card['organisation']['name'], $card['province'], $card['town']]);
        $this->assertNotNull($card['organisation']['verified_at']);
        $this->assertArrayNotHasKey('created_by', $card);

        $detail = $this->getJson("/api/v1/opportunities/{$published}", self::SPA)->assertOk()->json('data');
        $this->assertSame('Install panels.', $detail['responsibilities']);
        $this->assertArrayNotHasKey('created_by', $detail);
        $this->getJson("/api/v1/opportunities/{$draft}", self::SPA)->assertNotFound();
        $this->getJson('/api/v1/opportunities/'.Str::uuid(), self::SPA)->assertNotFound();
        $this->getJson('/api/v1/opportunities/not-a-uuid', self::SPA)->assertNotFound();
    }

    public function test_full_text_search_covers_title_skills_and_description(): void
    {
        $skill = Skill::where('status', 'active')->firstOrFail();
        $a = $this->posting(['title' => 'Accounts assistant', 'description' => 'Bookkeeping for a busy office.']);
        $b = $this->posting(['title' => 'Field officer', 'description' => 'Visit farmers.', 'skills' => [['custom_name' => 'Irrigation design']]]);
        $c = $this->posting(['title' => 'Data clerk', 'description' => 'Enter records.', 'skills' => [['skill_id' => $skill->id]]]);

        $this->assertSame([$a], array_column($this->search(['q' => 'accounts']), 'id'));
        $this->assertSame([$a], array_column($this->search(['q' => 'bookkeeping']), 'id'), 'Description');
        $this->assertSame([$b], array_column($this->search(['q' => 'irrigation']), 'id'), 'Own-wording skill');
        $this->assertContains($c, array_column($this->search(['q' => $skill->name]), 'id'), 'Catalogue skill');
        $this->assertSame([], $this->search(['q' => 'astronaut']));
        $this->getJson('/api/v1/opportunities?q='.str_repeat('a', 101), self::SPA)->assertUnprocessable();
        $this->assertCount(3, $this->search(['q' => '"unbalanced -']) ?: $this->search(), 'Websearch syntax never errors');
    }

    public function test_filters_narrow_the_results(): void
    {
        $industry = Industry::where('status', 'active')->firstOrFail();
        $other = $this->organisation('Lusaka Agritech Ltd', extra: ['industry_id' => $industry->id]);
        $job = $this->posting();
        $remote = $this->posting(['title' => 'Remote developer', 'work_arrangement' => 'remote', 'province_id' => null, 'experience_level' => 'mid']);
        $unpaid = $this->posting(['type' => 'internship', 'title' => 'Volunteer intern', 'pay_min' => null, 'pay_period' => null, 'is_paid' => false,
            'duration_weeks' => 8, 'supervisor_role' => 'Manager', 'learning_objectives' => 'Learn.', 'counts_as_attachment' => true], $other);
        $soon = $this->posting(['title' => 'Closing soon role', 'closing_date' => now('Africa/Lusaka')->addDays(3)->toDateString()]);

        $ids = fn (array $q) => array_column($this->search($q), 'id');
        $this->assertSame([$unpaid], $ids(['type' => 'internship']));
        $this->assertSame([$remote], $ids(['remote' => 1]));
        $this->assertEqualsCanonicalizing([$job, $soon, $unpaid], $ids(['province' => Province::where('slug', 'copperbelt')->value('id')]));
        $this->assertSame([$remote], $ids(['experience' => 'mid']));
        $this->assertSame([$unpaid], $ids(['paid' => 'unpaid']));
        $this->assertNotContains($unpaid, $ids(['paid' => 'paid']));
        $this->assertSame([$unpaid], $ids(['industry' => $industry->id]));
        $this->assertSame([$soon], $ids(['closing_soon' => 1]));
        $this->getJson('/api/v1/opportunities?type=gig&page=0', self::SPA)->assertUnprocessable()->assertJsonValidationErrors(['type', 'page']);
    }

    public function test_results_sort_by_newest_closing_soonest_or_best_match(): void
    {
        $late = $this->posting(['title' => 'Solar sales officer', 'description' => 'Sell products to homes.', 'closing_date' => now('Africa/Lusaka')->addDays(40)->toDateString()]);
        Carbon::setTestNow(now()->addMinute());
        $soon = $this->posting(['title' => 'Electrical engineer', 'description' => 'Maintain solar systems.', 'closing_date' => now('Africa/Lusaka')->addDays(5)->toDateString()]);
        Carbon::setTestNow(now()->addMinute());
        $newest = $this->posting(['title' => 'Driver', 'description' => 'Drive the delivery van.', 'closing_date' => now('Africa/Lusaka')->addDays(20)->toDateString()]);
        Carbon::setTestNow();

        $ids = fn (array $q) => array_column($this->search($q), 'id');
        $this->assertSame([$newest, $soon, $late], $ids([]), 'Newest first by default');
        $this->assertSame([$soon, $newest, $late], $ids(['sort' => 'closing']));
        $this->assertSame([$late, $soon], $ids(['q' => 'solar']), 'Best match by default when searching: a title match ranks above a description match');
        $this->assertSame([$soon, $late], $ids(['q' => 'solar', 'sort' => 'newest']));
        $this->getJson('/api/v1/opportunities?sort=random', self::SPA)->assertUnprocessable()->assertJsonValidationErrors('sort');

        $card = $this->search(['sort' => 'closing'])[0];
        $this->assertSame(2, $card['openings']);
        $this->assertSame('23:59:59', Carbon::parse($card['closes_at'])->setTimezone('Africa/Lusaka')->format('H:i:s'), 'The exact closing moment for the countdown');
    }

    public function test_an_opportunity_comes_with_up_to_four_similar_open_ones(): void
    {
        $main = $this->posting(['title' => 'Main role']);
        $sameBoth = $this->posting(['title' => 'Same type and province']);
        $remote = $this->posting(['title' => 'Same type elsewhere', 'work_arrangement' => 'remote', 'province_id' => null]);
        $internship = $this->posting(['type' => 'internship', 'title' => 'Internship here', 'is_paid' => true, 'duration_weeks' => 8,
            'supervisor_role' => 'Engineer', 'learning_objectives' => 'Learn.', 'counts_as_attachment' => false]);
        $closed = $this->posting(['title' => 'Closed similar role']);
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$closed}/close")->assertOk();
        foreach (range(1, 3) as $i) {
            $this->posting(['title' => "Extra {$i}"]);
        }

        $similar = $this->getJson("/api/v1/opportunities/{$main}", self::SPA)->assertOk()->json('similar');
        $ids = array_column($similar, 'id');
        $this->assertCount(4, $ids);
        $this->assertNotContains($main, $ids);
        $this->assertNotContains($closed, $ids, 'Only open postings');
        $this->assertNotContains($internship, $ids, 'Same type and province ranked before province only');
        $this->assertNotContains($remote, $ids, 'Same type and province ranked before type only');
        $this->assertContains($sameBoth, $ids);
    }

    public function test_closed_postings_stay_viewable_for_thirty_days_and_postings_appear_from_their_opening_date(): void
    {
        $closed = $this->posting(['title' => 'Closed role']);
        $open = $this->posting(['title' => 'Open role']);
        $later = $this->posting(['title' => 'Opens next week', 'opens_on' => now('Africa/Lusaka')->addWeek()->toDateString()]);
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$closed}/close")->assertOk();

        $results = $this->search();
        $this->assertSame([$open, $closed], array_column($results, 'id'), 'Open first, closed after; not yet open hidden');
        $this->assertSame('closed', $results[1]['status']);
        $this->getJson("/api/v1/opportunities/{$later}", self::SPA)->assertNotFound();

        Carbon::setTestNow(now()->addDays(31));
        $this->assertNotContains($closed, array_column($this->search(), 'id'));
        $this->getJson("/api/v1/opportunities/{$closed}", self::SPA)->assertNotFound();
        Carbon::setTestNow();
    }

    public function test_only_verified_organisations_have_a_public_page(): void
    {
        $this->posting();
        $data = $this->getJson("/api/v1/organisations/{$this->org}", self::SPA)->assertOk()->json('data');
        $this->assertSame(['Copperbelt Solar Ltd', 1], [$data['name'], count($data['postings'])]);
        $this->assertArrayNotHasKey('contact_email', $data);
        $unverified = $this->organisation('Unverified Ltd', verified: false);
        $this->getJson("/api/v1/organisations/{$unverified}", self::SPA)->assertNotFound();

        Carbon::setTestNow(now()->addYear()->addDay());
        $this->getJson("/api/v1/organisations/{$this->org}", self::SPA)->assertNotFound();
        Carbon::setTestNow();
    }

    public function test_young_people_save_opportunities_privately(): void
    {
        $posting = $this->posting();
        $draft = $this->posting(['title' => 'Draft'], publish: false);
        $youth = User::factory()->withRoles('youth')->create();

        $this->freshRequestGuards();
        $this->flushSession();
        $this->putJson("/api/v1/me/saved-opportunities/{$posting}")->assertUnauthorized();
        $this->actingAsFresh($this->owner)->putJson("/api/v1/me/saved-opportunities/{$posting}")->assertForbidden();
        $this->actingAs($youth)->putJson("/api/v1/me/saved-opportunities/{$draft}")->assertNotFound();
        $this->actingAs($youth)->putJson("/api/v1/me/saved-opportunities/{$posting}")->assertOk();
        $this->actingAs($youth)->putJson("/api/v1/me/saved-opportunities/{$posting}")->assertOk();
        $this->assertSame(1, SavedOpportunity::count(), 'Saving twice keeps one bookmark');
        $this->actingAs($youth)->getJson('/api/v1/me/saved-opportunities/ids')->assertJsonPath('data', [$posting]);
        $this->actingAs($youth)->getJson('/api/v1/me/saved-opportunities')->assertJsonPath('data.0.available', true)
            ->assertJsonPath('data.0.posting.title', 'Solar installation technician');

        $other = User::factory()->withRoles('youth')->create();
        $this->actingAs($other)->getJson('/api/v1/me/saved-opportunities')->assertJsonPath('data', []);

        // A posting that is no longer public stays in the list, marked unavailable.
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$posting}/close")->assertOk();
        Carbon::setTestNow(now()->addDays(31));
        $this->actingAs($youth)->getJson('/api/v1/me/saved-opportunities')->assertJsonPath('data.0.available', false);
        Carbon::setTestNow();

        $this->actingAs($youth)->deleteJson("/api/v1/me/saved-opportunities/{$posting}")->assertNoContent();
        $this->assertSame(0, SavedOpportunity::count());
    }

    public function test_saved_opportunities_need_a_published_posting_in_the_database_too(): void
    {
        $draft = $this->posting(['title' => 'Draft'], publish: false);
        $youth = User::factory()->withRoles('youth')->create();
        try {
            DB::transaction(fn () => SavedOpportunity::create(['user_id' => $youth->id, 'posting_id' => $draft]));
            $this->fail('A draft was saved');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Only a published posting can be saved', $e->getMessage());
        }
        $this->assertSame(Posting::DRAFT, Posting::findOrFail($draft)->status);
        $this->assertNotNull(Organisation::find($this->org));
    }
}
