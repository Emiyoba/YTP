<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ContentRestrictionReasonChange;
use App\Modules\Talent\Moderation\Models\ModerationException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Checkpoint 4.3 P2: restrict, correct a reason and lift (M2_PLAN §1c rules 1, 5, 10, 14, 15). */
class RestrictionsApiTest extends ModerationTestCase
{
    /** @return array<string, array{string}> */
    public static function moderators(): array
    {
        return ['IAZ administrator' => ['iaz_admin'], 'super administrator' => ['super_admin']];
    }

    #[DataProvider('moderators')]
    public function test_moderators_can_restrict_correct_and_lift(string $role): void
    {
        $this->actingAs($this->user($role));
        $id = $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => '  Rude   Wording ', 'reason' => 'abusive'])
            ->assertOk()->assertJsonPath('data.term', 'rude wording')->assertJsonPath('data.status', 'active')->json('data.id');

        $this->postJson("/api/v1/admin/moderation/restrictions/{$id}/correct-reason", ['reason' => 'threatening', 'rationale' => 'Better fits the wording.'])
            ->assertOk()->assertJsonPath('data.reason', 'threatening')->assertJsonPath('data.reason_history.0.previous_reason', 'abusive');
        $this->postJson("/api/v1/admin/moderation/restrictions/{$id}/lift", [])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson("/api/v1/admin/moderation/restrictions/{$id}/lift", ['confirm' => true])->assertOk()->assertJsonPath('data.status', 'lifted');
        $this->postJson("/api/v1/admin/moderation/restrictions/{$id}/lift", ['confirm' => true])->assertStatus(409);
        $this->assertSame($id, ContentRestriction::sole()->id, 'one row, kept after lifting');
    }

    public function test_everyone_else_is_refused(): void
    {
        $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'x', 'reason' => 'other'])->assertUnauthorized();
        foreach (['iaz_catalogue_editor', 'iaz_staff', 'youth', 'client', 'employer', 'mentor', 'training_partner'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->getJson('/api/v1/admin/moderation/restrictions')->assertForbidden();
            $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'x', 'reason' => 'other'])->assertForbidden();
        }
        $this->assertSame(0, ContentRestriction::count());
    }

    public function test_responses_are_identical_whether_or_not_anyone_uses_the_wording(): void
    {
        $this->customSkill($this->youth(), 'Used wording');
        $this->actingAs($this->user('iaz_admin'));
        $used = $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'Used wording', 'reason' => 'abusive']);
        $unused = $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'Unused wording', 'reason' => 'abusive']);

        $this->assertSame($used->status(), $unused->status());
        $shape = fn ($r) => array_keys($r->json('data'));
        $this->assertSame($shape($used), $shape($unused));
        $this->assertStringNotContainsString('count', $used->getContent().$unused->getContent());
        $this->getJson('/api/v1/admin/moderation/restrictions')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_wording_that_is_also_in_the_catalogue_needs_confirmation_but_is_never_blocked(): void
    {
        $this->actingAs($this->user('super_admin'));
        $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'MS Excel', 'reason' => 'other'])
            ->assertUnprocessable()->assertJsonPath('errors.confirm_catalogue_overlap.0', 'This wording is also a catalogue skill or alias. The restriction affects custom entries only; the catalogue entry and its aliases are not affected.');
        $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'MS Excel', 'reason' => 'other', 'confirm_catalogue_overlap' => true])->assertOk();

        // The catalogue skill is unaffected: still searchable and selectable.
        $this->actingAsFresh($this->youth());
        $this->getJson('/api/v1/reference/skills?search=ms%20excel')->assertJsonPath('data.0.name', 'Microsoft Excel');
    }

    public function test_restricting_an_already_restricted_wording_creates_no_duplicate(): void
    {
        $this->actingAs($this->user('iaz_admin'));
        $a = $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'Same', 'reason' => 'abusive'])->json('data.id');
        $b = $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'SAME', 'reason' => 'other'])->json('data.id');
        $this->assertSame($a, $b);
        $this->assertSame(1, ContentRestriction::count());
    }

    public function test_a_reason_correction_keeps_the_restriction_and_its_exceptions(): void
    {
        $entry = $this->customSkill($this->youth(), 'Context wording');
        $restriction = $this->restriction('Context wording');
        $exception = $this->exception($entry, $restriction);

        $this->actingAs($this->user('iaz_admin'));
        $this->postJson("/api/v1/admin/moderation/restrictions/{$restriction->id}/correct-reason", ['reason' => 'abusive', 'rationale' => 'Same reason.'])->assertUnprocessable();
        $this->postJson("/api/v1/admin/moderation/restrictions/{$restriction->id}/correct-reason", ['reason' => 'other', 'rationale' => 'Recorded the wrong reason.'])->assertOk();

        $this->assertSame('active', $exception->fresh()->status);
        $this->assertSame(1, ContentRestrictionReasonChange::where('restriction_id', $restriction->id)->count());
    }

    public function test_lifting_supersedes_pending_appeals_and_ends_exceptions(): void
    {
        $owner = $this->youth();
        $restriction = $this->restriction('Lift me');
        $pending = $this->appeal($this->customSkill($owner, 'Lift me'), $restriction);
        $exception = $this->exception($this->customSkill($this->youth(), 'Lift me'), $restriction);

        $this->actingAs($this->user('super_admin'));
        $this->postJson("/api/v1/admin/moderation/restrictions/{$restriction->id}/lift", ['confirm' => true])->assertOk();

        $this->assertSame('superseded', $pending->fresh()->status);
        $this->assertSame(['ended', 'restriction_lifted'], [$exception->fresh()->status, $exception->fresh()->end_reason]);
    }

    public function test_moderation_never_changes_profile_rows_and_audits_ids_only(): void
    {
        $entry = $this->customSkill($this->youth(), 'Secret slur');
        $before = DB::table('talent_skills')->orderBy('id')->get()->toArray();

        $this->actingAs($this->user('iaz_admin'));
        $id = $this->postJson('/api/v1/admin/moderation/restrictions', ['kind' => 'skill', 'term' => 'Secret slur', 'reason' => 'abusive', 'internal_note' => 'Internal only'])->json('data.id');
        $this->postJson("/api/v1/admin/moderation/restrictions/{$id}/correct-reason", ['reason' => 'discriminatory', 'rationale' => 'Corrected.'])->assertOk();
        $this->postJson("/api/v1/admin/moderation/restrictions/{$id}/lift", ['confirm' => true])->assertOk();

        $this->assertEquals($before, DB::table('talent_skills')->orderBy('id')->get()->toArray());
        $this->assertNotNull($entry->fresh());
        $actions = AuditLog::where('action', 'like', 'moderation.%')->orderBy('created_at')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['moderation.term_restricted', 'moderation.reason_corrected', 'moderation.term_lifted'], $actions);
        foreach (AuditLog::where('action', 'like', 'moderation.%')->get() as $log) {
            $json = json_encode($log->toArray());
            $this->assertStringNotContainsString('slur', strtolower($json));
            $this->assertStringNotContainsString('Internal only', $json);
        }
        $this->assertSame(0, ModerationException::count());
    }
}
