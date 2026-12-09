<?php

namespace Tests\Feature\Entitlements;

use App\Models\User;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\TalentInvitation;
use App\Modules\Talent\Models\Province;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M5a.5 usage report (§1.3, E10) and the database guards (M5a.1): they hold if the API is bypassed. */
class EntitlementReportAndGuardTest extends EntitlementsTestCase
{
    private function refused(callable $statement, string $message): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Allowed, expected: {$message}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    /** Invitations sent by the organisation at the given times, the given ones marked applied. */
    private function invitations(array $times, int $applied = 0): void
    {
        $posting = (string) Str::uuid();
        DB::table('organisations')->where('id', $this->org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $this->org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        DB::table('postings')->insert([
            'id' => $posting, 'organisation_id' => $this->org->id, 'type' => 'job', 'title' => 'Report posting', 'status' => Posting::DRAFT, 'questions' => '[]',
            'description' => 'D', 'responsibilities' => 'R', 'requirements' => 'Q', 'experience_level' => 'entry', 'work_arrangement' => 'on_site',
            'province_id' => Province::value('id'), 'employment_type' => 'full_time', 'openings' => 1, 'closes_at' => now()->addDays(10),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('postings')->where('id', $posting)->update(['status' => 'published', 'published_at' => now(), 'no_fees_confirmed_at' => now()]);
        foreach ($times as $i => $at) {
            DB::table('talent_invitations')->insert(['id' => (string) Str::uuid7(), 'organisation_id' => $this->org->id, 'posting_id' => $posting,
                'user_id' => $this->user('youth')->id, 'status' => TalentInvitation::SENT, 'created_at' => $at, 'updated_at' => $at]);
        }
        // The first ones led to an application (as TalentDiscovery::markApplied does).
        TalentInvitation::where('posting_id', $posting)->orderBy('created_at')->limit($applied)->get()
            ->each(fn (TalentInvitation $i) => $i->forceFill(['status' => TalentInvitation::APPLIED, 'responded_at' => now()])->save());
    }

    public function test_the_report_shows_limits_reached_requests_and_what_each_agreement_produced_without_young_people(): void
    {
        $agreement = $this->agreement(['reference' => '=HYPERLINK("x")']);
        $this->add($agreement, [$this->org->id])->assertCreated();
        $this->travel(1)->hours();
        // 25 invitations within an hour: 5 went beyond the free 20, 2 led to an application.
        $this->invitations(array_map(fn ($i) => now()->subMinutes(50 - $i), range(0, 24)), applied: 2);
        app(Entitlements::class)->refused($this->org, self::FEATURE, 60);
        $request = $this->ask()->json('data.id');
        $this->travel(2)->hours();
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/requests/{$request}/decline", ['message' => 'Already in a partner programme.'])->assertOk();

        $r = $this->actingAsFresh($this->user('iaz_admin'))->getJson('/api/v1/admin/entitlements/report')->assertOk();
        $this->assertSame('Copperbelt Solar Ltd', $r->json('data.limits_reached.0.organisation.name'));
        $this->assertSame(1, $r->json('data.limits_reached.0.hours_refused'));
        $this->assertSame('60', $r->json('data.limits_reached.0.limit'));
        $this->assertSame(['made' => 1, 'open' => 0, 'granted' => 0, 'declined' => 1, 'withdrawn' => 0, 'median_hours_to_decide' => 2], $r->json('data.requests'));
        $this->assertSame(['sent' => 25, 'beyond_free' => 5, 'applied' => 2], $r->json('data.agreements.0.invitations'));
        $this->assertSame(1, $r->json('data.agreements.0.organisations_covered'));

        $csv = $this->actingAsFresh($this->officer)->get('/api/v1/admin/entitlements/report?format=csv')->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $body = $csv->getContent();
        $this->assertStringContainsString("'=HYPERLINK", $body, 'a formula is kept as text');
        $this->assertStringContainsString('Copperbelt Solar Ltd', $body);
        foreach (TalentInvitation::pluck('user_id') as $youth) {
            $this->assertStringNotContainsString(User::findOrFail($youth)->email, $body.$r->getContent());
        }
        $this->actingAsFresh($this->owner)->getJson('/api/v1/admin/entitlements/report')->assertForbidden();
        $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements/report?from=2027-01-10&to=2027-01-01')->assertStatus(422);
    }

    public function test_grants_are_decided_once_revoked_once_and_never_changed(): void
    {
        $grant = $this->grant(50);
        $this->refused(fn () => DB::table('entitlement_grants')->where('id', $grant->id)->update(['value' => 900]), 'What a grant gives never changes');
        $this->refused(fn () => DB::table('entitlement_grants')->where('id', $grant->id)->update(['ends_at' => now()->addYears(5)]), 'What a grant gives never changes');
        $this->refused(fn () => DB::table('entitlement_grants')->where('id', $grant->id)->update(['status' => 'rejected']), 'A grant is decided once');
        DB::table('entitlement_grants')->where('id', $grant->id)->update(['revoked_at' => now(), 'revoked_by' => $this->officer->id, 'revoke_reason' => 'Checking the database guard.']);
        $this->refused(fn () => DB::table('entitlement_grants')->where('id', $grant->id)->update(['revoked_at' => null, 'revoked_by' => null, 'revoke_reason' => null]), 'decided once and revoked once');
    }

    public function test_the_database_keeps_two_people_twelve_months_and_the_agreement_rules(): void
    {
        $base = ['feature' => self::FEATURE, 'organisation_id' => $this->org->id, 'value' => 50, 'reason' => self::REASON, 'created_at' => now(), 'updated_at' => now()];
        $this->refused(fn () => DB::table('entitlement_grants')->insert($base + ['id' => (string) Str::uuid7(), 'source' => 'complimentary', 'status' => 'approved',
            'starts_at' => now(), 'ends_at' => now()->addMonth(), 'requested_by' => $this->officer->id, 'decided_by' => $this->officer->id, 'decided_at' => now()]),
            'An individual grant starts requested');
        $this->refused(fn () => DB::table('entitlement_grants')->insert($base + ['id' => (string) Str::uuid7(), 'source' => 'complimentary', 'status' => 'requested',
            'starts_at' => now(), 'ends_at' => now()->addMonths(13), 'requested_by' => $this->officer->id]), 'entitlement_grants_dates_check');
        $id = $this->requestGrant()->json('data.id');
        $this->refused(fn () => DB::table('entitlement_grants')->where('id', $id)->update(['status' => 'approved', 'decided_by' => $this->officer->id, 'decided_at' => now()]),
            'entitlement_grants_two_people_check');

        $agreement = $this->agreement(['max_organisations' => 1]);
        $this->add($agreement, [$this->org->id])->assertCreated();
        $other = $this->organisation('Kafue Traders');
        $this->refused(fn () => DB::table('entitlement_grants')->insert(['id' => (string) Str::uuid7(), 'feature' => self::FEATURE, 'organisation_id' => $other->id, 'value' => 60,
            'reason' => self::REASON, 'source' => 'sponsored', 'agreement_id' => $agreement, 'status' => 'approved', 'starts_at' => now(),
            'ends_at' => now()->addMonth(), 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]), 'The agreement already covers its most organisations');
        $this->refused(fn () => DB::table('entitlement_grants')->where('agreement_id', $agreement)->update(['value' => 900]), 'What a grant gives never changes');
        $this->refused(fn () => DB::table('partner_agreement_terms')->where('agreement_id', $agreement)->update(['value' => 900]), 'Agreement terms never change');
        $this->refused(fn () => DB::table('partner_agreements')->where('id', $agreement)->update(['max_organisations' => 900]), 'An agreement never changes');
        $this->refused(fn () => DB::table('partner_agreements')->where('id', $agreement)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $this->officer->id]),
            'A cancellation is confirmed by someone other than the person who asked');
    }

    public function test_the_catalogue_changes_only_by_migration_and_requests_are_decided_once(): void
    {
        $this->refused(fn () => DB::table('entitlement_definitions')->update(['free_value' => 1000]), 'The feature catalogue changes only by a migration');
        $this->refused(fn () => DB::table('entitlement_definitions')->delete(), 'The feature catalogue changes only by a migration');
        $request = $this->ask()->json('data.id');
        $this->refused(fn () => DB::table('entitlement_requests')->where('id', $request)->update(['status' => 'withdrawn', 'decided_by' => $this->owner->id, 'decided_at' => now()]),
            'Only the person who asked withdraws');
        $this->refused(fn () => DB::table('entitlement_requests')->where('id', $request)->update(['reason' => 'Something else entirely.']), 'A request is decided once and never changed');
        $this->refused(fn () => DB::table('entitlement_requests')->insert(['id' => (string) Str::uuid7(), 'organisation_id' => $this->org->id, 'feature' => self::FEATURE,
            'asked_by' => $this->owner->id, 'reason' => 'A second open request.', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]), 'entitlement_requests_one_open');
        $this->refused(fn () => DB::table('entitlement_refusals')->insert(['feature' => self::FEATURE, 'organisation_id' => $this->org->id, 'limit_value' => 20, 'hour' => now()->startOfHour(), 'created_at' => now()])
            && DB::table('entitlement_refusals')->update(['limit_value' => 1]), 'Refusals are never changed');
    }

    public function test_everything_goes_with_the_organisation(): void
    {
        $this->grant(50);
        $this->ask()->assertCreated();
        app(Entitlements::class)->refused($this->org, self::FEATURE, 50);
        DB::table('organisations')->where('id', $this->org->id)->delete();
        foreach (['entitlement_grants', 'entitlement_requests', 'entitlement_refusals'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame(0, EntitlementGrant::count());
    }
}
