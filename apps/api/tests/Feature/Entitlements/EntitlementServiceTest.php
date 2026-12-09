<?php

namespace Tests\Feature\Entitlements;

use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Services\Entitlements;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use LogicException;

/** M5a.1 (D-139): the service decides from the free default and current grants, within its boundaries. */
class EntitlementServiceTest extends EntitlementsTestCase
{
    private function service(): Entitlements
    {
        return app(Entitlements::class);
    }

    public function test_the_free_default_applies_without_a_grant_and_the_best_current_grant_raises_it(): void
    {
        $this->assertSame(20, $this->service()->limit($this->org, self::FEATURE));
        $this->assertSame(15, $this->service()->remaining($this->org, self::FEATURE, 5));
        $this->assertSame(0, $this->service()->remaining($this->org, self::FEATURE, 25));

        $this->grant(40);
        $this->grant(30, ['source' => 'staff_correction']);
        $this->assertSame(40, $this->service()->limit($this->org, self::FEATURE));
        $why = $this->service()->explain($this->org, self::FEATURE);
        $this->assertSame(40, $why['grant']['value']);
        $this->assertSame('complimentary', $why['grant']['source']);
        $this->assertNull($why['ended_recently']);

        // Another organisation is not affected.
        $this->assertSame(20, $this->service()->limit($this->organisation('Kafue Traders'), self::FEATURE));
    }

    public function test_grants_not_started_ended_revoked_requested_or_rejected_give_nothing(): void
    {
        $this->grant(30, ['starts_on' => $this->date(3), 'ends_on' => $this->date(10)]);
        $requested = $this->requestGrant(['value' => 90])->assertCreated()->json('data.id');
        $rejected = $this->requestGrant(['value' => 80])->assertCreated()->json('data.id');
        $this->decideGrant($rejected, 'reject')->assertOk();
        $revoked = $this->grant(70);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/grants/{$revoked->id}/revoke", ['reason' => 'Entered for the wrong organisation.'])->assertOk();
        $this->assertSame(20, $this->service()->limit($this->org, self::FEATURE));
        $this->assertNotNull($requested);

        $this->travel(4)->days();
        $this->assertSame(30, $this->service()->limit($this->org, self::FEATURE));
        $this->travel(8)->days();
        $this->assertSame(20, $this->service()->limit($this->org, self::FEATURE));
    }

    public function test_a_suspended_organisation_gets_the_free_default_until_the_suspension_is_lifted(): void
    {
        $this->grant(50);
        $this->org->forceFill(['suspended_at' => now()])->save();
        $this->assertSame(20, $this->service()->limit($this->org->fresh(), self::FEATURE));
        $this->assertTrue($this->service()->explain($this->org->fresh(), self::FEATURE)['suspended']);
        $this->org->forceFill(['suspended_at' => null])->save();
        $this->assertSame(50, $this->service()->limit($this->org->fresh(), self::FEATURE));
    }

    public function test_a_persons_grants_never_reach_an_organisation_and_the_reverse(): void
    {
        $this->define('talent.boost', 'person', 'boolean');
        $this->assertFalse($this->service()->can($this->owner, 'talent.boost'));
        $id = $this->requestGrant(['holder' => 'person', 'user_id' => $this->owner->id, 'organisation_id' => null, 'feature' => 'talent.boost', 'value' => 1])->assertCreated()->json('data.id');
        $this->decideGrant($id)->assertOk();
        $this->assertTrue($this->service()->can($this->owner, 'talent.boost'));
        $this->assertSame(20, $this->service()->limit($this->org, self::FEATURE));

        // A feature is asked about for its own kind of holder only.
        $this->expectException(LogicException::class);
        $this->service()->limit($this->owner, self::FEATURE);
    }

    public function test_the_wrong_holder_or_value_is_refused(): void
    {
        $this->define('talent.boost', 'person', 'boolean');
        $this->requestGrant(['feature' => 'talent.boost', 'value' => 1])->assertStatus(422)->assertJsonPath('message', 'Choose a feature organisations hold.');
        $this->requestGrant(['value' => 20])->assertStatus(422)->assertJsonPath('message', 'The value must be more than the free 20 and at most 1000.');
        $this->requestGrant(['value' => 1001])->assertStatus(422);
        $this->requestGrant(['source' => 'sponsored'])->assertJsonValidationErrors('source');
    }

    public function test_the_three_periods(): void
    {
        $this->define('employer.daily_thing', 'organisation', 'limit', 5, 'day');
        $this->define('employer.monthly_thing', 'organisation', 'limit', 5, 'month');
        $this->travelTo(Carbon::parse('2027-03-15 08:30', 'Africa/Lusaka'));
        $this->assertSame('2027-03-14T06:30:00Z', $this->service()->windowStart(self::FEATURE)->toIso8601ZuluString());
        $this->assertSame('2027-03-14T22:00:00Z', $this->service()->windowStart('employer.daily_thing')->toIso8601ZuluString());
        $this->assertSame('2027-02-28T22:00:00Z', $this->service()->windowStart('employer.monthly_thing')->toIso8601ZuluString());
    }

    public function test_a_grant_that_ended_in_the_last_thirty_days_is_named_then_forgotten(): void
    {
        $grant = $this->grant(50, ['ends_on' => $this->date(5)]);
        $this->travel(7)->days();
        $why = app(Entitlements::class)->explain($this->org, self::FEATURE);
        $this->assertSame(20, $why['value']);
        $this->assertSame($grant->ends_at->toIso8601ZuluString(), $why['ended_recently']['ended_at']);
        $this->assertFalse($why['ended_recently']['revoked']);
        $this->travel(30)->days();
        $this->assertNull(app(Entitlements::class)->explain($this->org, self::FEATURE)['ended_recently']);
    }

    public function test_refusals_are_recorded_at_most_once_an_hour(): void
    {
        $this->travelTo(now()->startOfHour()->addMinutes(5));
        $this->service()->refused($this->org, self::FEATURE, 20);
        $this->service()->refused($this->org, self::FEATURE, 20);
        $this->travel(30)->minutes();
        $this->service()->refused($this->org, self::FEATURE, 20);
        $this->assertSame(1, DB::table('entitlement_refusals')->count());
        $this->travel(1)->hours();
        $this->service()->refused($this->org, self::FEATURE, 20);
        $this->assertSame(2, DB::table('entitlement_refusals')->count());
    }

    /** M5a §1: every module asks the service; only the Entitlements module reads grants. */
    public function test_no_other_module_reads_grants_directly(): void
    {
        $offenders = collect(File::allFiles(app_path()))
            ->reject(fn ($f) => str_starts_with(str_replace('\\', '/', $f->getPathname()), str_replace('\\', '/', app_path('Modules/Entitlements'))))
            ->filter(fn ($f) => preg_match('/EntitlementGrant\b|entitlement_grants|PartnerAgreement\b|partner_agreements/', $f->getContents()))
            ->map(fn ($f) => $f->getRelativePathname())->values()->all();
        $this->assertSame([], $offenders);
        $this->assertTrue(class_exists(EntitlementGrant::class));
    }
}
