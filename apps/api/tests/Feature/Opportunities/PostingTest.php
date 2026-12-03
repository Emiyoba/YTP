<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\PostingRevision;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\Skill;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.3 (D-102, D-105, M3_PLAN §M3.3): job and internship postings. Members create drafts; only a
 * verified organisation publishes complete postings with the no-fees confirmation; after
 * publication core-term changes are recorded; closed postings are frozen.
 */
class PostingTest extends DocumentsTestCase
{
    private function employer(): User
    {
        return User::factory()->withRoles('employer')->create();
    }

    private function organisation(User $owner, bool $verified = true): string
    {
        $id = $this->actingAs($owner)->postJson('/api/v1/employer/organisations', ['name' => 'Copperbelt Solar Ltd', 'type' => 'company', 'contact_email' => 'hiring@solar.example'])
            ->assertCreated()->json('data.id');
        if ($verified) {
            $this->verify($id);
        }

        return $id;
    }

    private function verify(string $id): void
    {
        DB::table('organisations')->where('id', $id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
    }

    private function url(string $org, string $suffix = ''): string
    {
        return "/api/v1/employer/organisations/{$org}/postings{$suffix}";
    }

    /** @return array<string, mixed> */
    private function complete(array $overrides = []): array
    {
        return array_replace([
            'type' => 'job', 'title' => 'Solar installation technician',
            'description' => 'Install and maintain solar systems for schools and clinics.',
            'responsibilities' => 'Install panels. Wire inverters. Train users.',
            'requirements' => 'A trade certificate in electrical installation.',
            'education_level' => 'certificate', 'experience_level' => 'entry',
            'province_id' => Province::where('slug', 'copperbelt')->value('id'), 'town' => 'Kitwe',
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 2,
            'closing_date' => now('Africa/Lusaka')->addDays(30)->toDateString(),
            'questions' => ['Do you hold a driving licence?'],
            'pay_min' => 6000, 'pay_max' => 8000, 'pay_period' => 'month',
        ], $overrides);
    }

    private function draft(User $user, string $org, array $overrides = []): string
    {
        return $this->actingAs($user)->postJson($this->url($org), $this->complete($overrides))->assertCreated()->json('data.id');
    }

    private function publish(User $user, string $org, string $id, bool $confirm = true): TestResponse
    {
        return $this->actingAs($user)->postJson($this->url($org, "/{$id}/publish"), $confirm ? ['confirm_no_fees' => true] : []);
    }

    public function test_members_create_drafts_and_outsiders_get_404(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner, verified: false);
        $this->actingAs($owner)->postJson($this->url($org), [])->assertUnprocessable()->assertJsonValidationErrors(['type', 'title']);
        $this->actingAs($owner)->postJson($this->url($org), ['type' => 'gig', 'title' => 'x', 'pay_min' => 0])->assertUnprocessable()->assertJsonValidationErrors(['type', 'title', 'pay_min']);

        $data = $this->actingAs($owner)->postJson($this->url($org), ['type' => 'job', 'title' => "  Field\u{0007} officer  "])->assertCreated()->json('data');
        $this->assertSame(['Field officer', 'draft', true], [$data['title'], $data['status'], $data['can_manage']]);
        $this->assertContains('description', array_column($data['missing'], 'field'));
        $this->assertEquals(['organisation_id' => $org, 'posting_id' => $data['id'], 'type' => 'job'], AuditLog::where('action', 'posting.created')->sole()->metadata);

        $this->actingAs($owner)->getJson($this->url($org))->assertOk()->assertJsonPath('data.0.id', $data['id'])->assertJsonPath('can_publish', false);
        $this->actingAs($this->employer())->getJson($this->url($org))->assertNotFound();
        $this->actingAs($this->employer())->getJson($this->url($org, "/{$data['id']}"))->assertNotFound();
        $this->actingAs(User::factory()->withRoles('youth')->create())->getJson($this->url($org))->assertForbidden();

        $other = $this->organisation($this->employer());
        $this->actingAs($owner)->getJson($this->url($org, '/'.Posting::where('organisation_id', $org)->value('id')))->assertOk();
        $this->actingAs($owner)->getJson("/api/v1/employer/organisations/{$other}/postings/{$data['id']}")->assertNotFound();
    }

    public function test_only_a_verified_organisation_publishes_a_complete_posting_with_the_no_fees_confirmation(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner, verified: false);
        $id = $this->draft($owner, $org, ['description' => null]);
        $this->publish($owner, $org, $id)->assertStatus(409);
        $this->verify($org);

        $this->publish($owner, $org, $id, confirm: false)->assertUnprocessable()->assertJsonValidationErrors('confirm_no_fees');
        $this->publish($owner, $org, $id)->assertUnprocessable()->assertJsonValidationErrors(['publish', 'description']);
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['description' => 'Install and maintain solar systems.'])->assertOk();

        $data = $this->publish($owner, $org, $id)->assertOk()->json('data');
        $this->assertSame(['published', []], [$data['status'], $data['missing']]);
        $posting = Posting::findOrFail($id);
        $this->assertNotNull($posting->no_fees_confirmed_at);
        $this->assertSame(now('Africa/Lusaka')->toDateString(), $posting->opens_on->toDateString());
        $this->assertSame('23:59:59', $posting->closes_at->setTimezone('Africa/Lusaka')->format('H:i:s'), 'Closes at the end of the day in Lusaka');
        $this->publish($owner, $org, $id)->assertStatus(409);
        $this->assertSame(1, AuditLog::where('action', 'posting.published')->count());
    }

    public function test_internships_must_declare_paid_or_unpaid_and_carry_their_extra_fields(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $id = $this->draft($owner, $org, ['type' => 'internship', 'title' => 'Engineering intern', 'pay_min' => null, 'pay_max' => null, 'pay_period' => null]);
        $errors = $this->publish($owner, $org, $id)->assertUnprocessable()->json('errors');
        $this->assertEqualsCanonicalizing(['publish', 'duration_weeks', 'is_paid', 'supervisor_role', 'learning_objectives', 'counts_as_attachment'], array_keys($errors));

        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['is_paid' => false, 'pay_min' => 1500, 'pay_period' => 'month'])
            ->assertUnprocessable()->assertJsonValidationErrors('pay_min');
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['is_paid' => true, 'duration_weeks' => 12, 'supervisor_role' => 'Site engineer',
            'learning_objectives' => 'Learn to size and install solar systems.', 'counts_as_attachment' => true])->assertOk();
        $this->publish($owner, $org, $id)->assertUnprocessable()->assertJsonValidationErrors('pay_min');
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['pay_min' => 1500, 'pay_period' => 'month'])->assertOk();
        $this->publish($owner, $org, $id)->assertOk()->assertJsonPath('data.is_paid', true)->assertJsonPath('data.duration_weeks', 12);

        // Jobs never carry internship fields.
        $job = $this->actingAs($owner)->postJson($this->url($org), ['type' => 'job', 'title' => 'Accountant', 'is_paid' => false, 'duration_weeks' => 4])->json('data');
        $this->assertSame([null, null], [$job['is_paid'], $job['duration_weeks']]);
    }

    public function test_pay_amounts_and_dates_are_checked(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $make = fn (array $o) => $this->actingAs($owner)->postJson($this->url($org), $this->complete($o));
        $make(['pay_min' => 8000, 'pay_max' => 6000])->assertUnprocessable()->assertJsonValidationErrors('pay_max');
        $make(['pay_min' => null, 'pay_max' => 6000, 'pay_period' => null])->assertUnprocessable()->assertJsonValidationErrors('pay_min');
        $make(['pay_period' => null])->assertUnprocessable()->assertJsonValidationErrors('pay_period');
        $make(['closing_date' => now('Africa/Lusaka')->subDay()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('closing_date');
        $make(['closing_date' => now('Africa/Lusaka')->addDays(181)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('closing_date');
        $make(['questions' => ['One?', 'Two?', 'Three?', 'Four?', 'Five?', 'Six?']])->assertUnprocessable()->assertJsonValidationErrors('questions');
        $make(['pay_min' => null, 'pay_max' => null, 'pay_period' => null])->assertCreated()->assertJsonPath('data.pay_min', null);
    }

    public function test_skills_are_catalogue_skills_or_own_wording_without_duplicates(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $skill = Skill::where('status', 'active')->firstOrFail();
        $data = $this->actingAs($owner)->postJson($this->url($org), $this->complete(['skills' => [
            ['skill_id' => $skill->id], ['custom_name' => 'Solar PV sizing'], ['custom_name' => 'solar pv  SIZING'], ['skill_id' => $skill->id],
        ]]))->assertCreated()->json('data.skills');
        $this->assertSame([[$skill->id, $skill->name, false], [null, 'Solar PV sizing', true]], array_map(fn ($s) => [$s['skill_id'], $s['name'], $s['custom']], $data));
        $this->actingAs($owner)->postJson($this->url($org), $this->complete(['skills' => [['skill_id' => (string) Str::uuid()]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('skills.0.skill_id');
    }

    public function test_recruiters_manage_only_their_own_postings(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $recruiter = $this->employer();
        OrganisationMember::create(['organisation_id' => $org, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);

        $ownersPosting = $this->draft($owner, $org);
        $mine = $this->draft($recruiter, $org, ['title' => 'Recruiter posting']);
        $list = $this->actingAs($recruiter)->getJson($this->url($org))->json('data');
        $this->assertEqualsCanonicalizing([[$ownersPosting, false], [$mine, true]], array_map(fn ($p) => [$p['id'], $p['can_manage']], $list));

        $this->actingAs($recruiter)->patchJson($this->url($org, "/{$ownersPosting}"), ['title' => 'Changed by recruiter'])->assertForbidden();
        $this->publish($recruiter, $org, $ownersPosting)->assertForbidden();
        $this->actingAs($recruiter)->deleteJson($this->url($org, "/{$ownersPosting}"))->assertForbidden();
        $this->publish($recruiter, $org, $mine)->assertOk();
        $this->actingAs($owner)->postJson($this->url($org, "/{$mine}/close"))->assertOk()->assertJsonPath('data.status', 'closed');
    }

    public function test_core_term_changes_after_publication_are_recorded_and_the_type_is_fixed(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $id = $this->draft($owner, $org);
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['pay_min' => 6500])->assertOk();
        $this->assertSame(0, PostingRevision::count(), 'Draft changes are not term changes');
        $this->publish($owner, $org, $id)->assertOk();

        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['type' => 'internship'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['description' => null])->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['description' => 'Updated description of the role.'])->assertOk()->assertJsonPath('data.revisions', []);

        $newDate = now('Africa/Lusaka')->addDays(45)->toDateString();
        $data = $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['pay_max' => 9000, 'closing_date' => $newDate, 'work_arrangement' => 'hybrid'])->assertOk()->json('data');
        $this->assertSame($newDate, $data['closing_date']);
        $this->assertEqualsCanonicalizing(['pay_max', 'closes_at', 'work_arrangement'], $data['revisions'][0]['fields']);
        $revision = PostingRevision::sole();
        $this->assertEquals(['from' => 8000, 'to' => 9000], $revision->changes['pay_max']);
        $this->assertEquals(['from' => 'on_site', 'to' => 'hybrid'], $revision->changes['work_arrangement']);
        $this->assertEqualsCanonicalizing(['pay_max', 'closes_at', 'work_arrangement'], AuditLog::where('action', 'posting.terms_changed')->sole()->metadata['fields']);
    }

    public function test_closing_freezes_the_posting_and_only_drafts_are_deleted(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $draft = $this->draft($owner, $org, ['title' => 'Draft only']);
        $id = $this->draft($owner, $org);
        $this->actingAs($owner)->postJson($this->url($org, "/{$id}/close"))->assertStatus(409);
        $this->actingAs($owner)->postJson($this->url($org, "/{$id}/archive"))->assertStatus(409);
        $this->publish($owner, $org, $id)->assertOk();
        $this->actingAs($owner)->deleteJson($this->url($org, "/{$id}"))->assertStatus(409);

        $this->actingAs($owner)->postJson($this->url($org, "/{$id}/close"))->assertOk()->assertJsonPath('data.closed_reason', 'by_hand');
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['title' => 'Too late'])->assertStatus(409);
        $this->actingAs($owner)->postJson($this->url($org, "/{$id}/archive"))->assertOk()->assertJsonPath('data.status', 'archived');

        $this->actingAs($owner)->deleteJson($this->url($org, "/{$draft}"))->assertNoContent();
        $this->assertNull(Posting::find($draft));
        $this->assertSame(1, AuditLog::where('action', 'posting.deleted')->count());
    }

    public function test_postings_close_automatically_at_the_closing_date(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $id = $this->draft($owner, $org, ['closing_date' => now('Africa/Lusaka')->toDateString()]);
        $this->publish($owner, $org, $id)->assertOk();

        Carbon::setTestNow(now('Africa/Lusaka')->endOfDay()->addMinute());
        $this->assertSame('closed', $this->actingAs($owner)->getJson($this->url($org, "/{$id}"))->json('data.status'), 'Shown as closed before the sweep');
        $this->actingAs($owner)->patchJson($this->url($org, "/{$id}"), ['title' => 'Late edit'])->assertStatus(409);
        Artisan::call('ytp:postings-close-past');
        $posting = Posting::findOrFail($id);
        $this->assertSame(['closed', 'deadline'], [$posting->status, $posting->closed_reason]);
        $this->assertSame(1, AuditLog::where('action', 'posting.closed')->count());
        Artisan::call('ytp:postings-close-past');
        $this->assertSame(1, AuditLog::where('action', 'posting.closed')->count(), 'Idempotent');
        Carbon::setTestNow();
    }

    public function test_an_organisation_keeps_at_most_fifty_open_postings(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $now = now();
        DB::table('postings')->insert(array_map(fn ($i) => [
            'id' => (string) Str::uuid(), 'organisation_id' => $org, 'type' => 'job', 'title' => "Posting {$i}",
            'status' => 'draft', 'questions' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ], range(1, Posting::MAX_OPEN_PER_ORGANISATION)));
        $this->actingAs($owner)->postJson($this->url($org), ['type' => 'job', 'title' => 'One too many'])->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_deleting_the_organisation_removes_its_postings(): void
    {
        $owner = $this->employer();
        $org = $this->organisation($owner);
        $id = $this->draft($owner, $org);
        $this->publish($owner, $org, $id)->assertOk();
        $this->actingAs($owner)->postJson($this->url($org, "/{$id}/close"))->assertOk();
        $this->actingAs($owner)->deleteJson("/api/v1/employer/organisations/{$org}", ['confirm_name' => 'Copperbelt Solar Ltd'])->assertNoContent();
        $this->assertSame(0, Posting::count());
        $this->assertNull(Organisation::find($org));
    }
}
