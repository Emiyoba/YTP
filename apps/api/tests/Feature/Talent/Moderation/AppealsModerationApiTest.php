<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationException;
use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use App\Modules\Talent\Moderation\Services\TalentContentVisibility;

/**
 * Checkpoint 4.3 P3: the pseudonymous queue, decisions and exceptions
 * (M2_PLAN §1c rules 3, 5, 6, 8, 13; P3 decisions 2, 4, 5).
 */
class AppealsModerationApiTest extends ModerationTestCase
{
    private function submitted(User $owner, string $wording): array
    {
        $entry = $this->customSkill($owner, $wording);
        $restriction = ContentRestriction::where('kind', 'skill')->where('term_key', mb_strtolower($wording))->where('status', 'active')->first()
            ?? $this->restriction($wording);
        $appeal = $this->actingAsFresh($owner)->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal", ['message' => 'Please review.'])->assertCreated()->json('data');

        return [$entry, $restriction, $appeal];
    }

    private function visibleIds(): array
    {
        return app(TalentContentVisibility::class)->visibleToOthers(TalentSkill::query())->pluck('id')->all();
    }

    public function test_the_queue_is_pseudonymous_and_shows_same_entry_history_only(): void
    {
        $owner = $this->youth();
        [$entry, , $first] = $this->submitted($owner, 'Queue word');
        $this->actingAsFresh($this->user('iaz_admin'))->postJson("/api/v1/admin/moderation/appeals/{$first['id']}/uphold")->assertOk();
        $this->submitted($owner, 'Other entry word'); // another entry, same person: must not be linked
        $second = $this->actingAsFresh($owner)->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->json('data');

        $res = $this->actingAsFresh($this->user('super_admin'))->getJson('/api/v1/admin/moderation/appeals')->assertOk();
        $row = collect($res->json('data'))->firstWhere('id', $second['id']);
        $this->assertSame([['case_reference' => $first['case_reference'], 'status' => 'upheld']], collect($row['history'])->map(fn ($h) => ['case_reference' => $h['case_reference'], 'status' => $h['status']])->all());
        $this->assertSame('abusive', $row['restriction']['reason']);
        foreach (['user_id', 'user', 'email', 'name', 'first_name'] as $field) {
            $this->assertArrayNotHasKey($field, $row);
        }
        $body = $res->getContent();
        $this->assertStringNotContainsString($owner->email, $body);
        $this->assertStringNotContainsString($owner->id, $body);
        $this->assertStringNotContainsString($owner->first_name, $body);
    }

    public function test_upholding_keeps_the_entry_hidden_and_never_touches_the_restriction(): void
    {
        [$entry, $restriction, $appeal] = $this->submitted($this->youth(), 'Uphold word');
        $before = $restriction->fresh()->toArray();
        $this->actingAsFresh($this->user('iaz_admin'))->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold", [
            'decision_note_for_owner' => 'This wording is not permitted.', 'internal_note' => 'Clear case.',
        ])->assertOk()->assertJsonPath('data.status', 'upheld');

        $this->assertEquals($before, $restriction->fresh()->toArray(), 'an appeal never lifts or changes the restriction');
        $this->assertNotContains($entry->id, $this->visibleIds());
        $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold")->assertStatus(409);

        // The owner sees the note written for them, never the internal note or decider.
        $this->actingAsFresh(User::findOrFail($entry->user_id));
        $mine = $this->getJson('/api/v1/me/moderation/appeals')->json('data.0');
        $this->assertSame(['upheld', 'This wording is not permitted.'], [$mine['status'], $mine['decision_note_for_owner']]);
        $this->assertStringNotContainsString('Clear case', $this->getJson('/api/v1/me/moderation/appeals')->getContent());
        $this->assertStringNotContainsString('Clear case', $this->getJson('/api/v1/me/talent/skills')->getContent());
    }

    public function test_an_exception_shows_that_entry_only_and_never_lifts_the_restriction(): void
    {
        $owner = $this->youth();
        [$entry, $restriction, $appeal] = $this->submitted($owner, 'Trade word');
        $other = $this->customSkill($this->youth(), 'Trade word');
        $before = $restriction->fresh()->toArray();

        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/grant-exception", [])
            ->assertUnprocessable()->assertJsonValidationErrors('rationale');
        $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/grant-exception", ['rationale' => 'A legitimate trade term.'])
            ->assertOk()->assertJsonPath('data.status', 'exception_granted');

        $exception = ModerationException::sole();
        $this->assertSame([$restriction->id, $entry->id, 'v1'], [$exception->restriction_id, $exception->entry_id, $exception->hmac_key_version]);
        $this->assertSame(app(ExceptionHasher::class)->hash('Trade word', 'v1'), $exception->wording_hmac);
        $this->assertSame([$entry->id], array_values(array_intersect($this->visibleIds(), [$entry->id, $other->id])), 'never another person\'s matching entry');
        $this->assertEquals($before, $restriction->fresh()->toArray());

        $this->actingAsFresh($owner);
        $this->assertSame(['hidden_from_others' => false, 'exception' => true], array_slice($this->getJson('/api/v1/me/talent/skills')->json('data.0.moderation'), 0, 2));
        $this->assertSame(1, AuditLog::where('action', 'moderation.exception_granted')->count());
        $this->assertStringNotContainsString('legitimate', strtolower(json_encode(AuditLog::where('action', 'moderation.exception_granted')->sole()->toArray())));
    }

    public function test_grant_is_refused_when_the_case_no_longer_matches(): void
    {
        $owner = $this->youth();
        $moderator = $this->user('iaz_admin');

        [$entry, , $appeal] = $this->submitted($owner, 'Changed word');
        TalentSkill::whereKey($entry->id)->update(['custom_name' => 'Changed words', 'custom_key' => 'changed words']); // raw change, bypassing hooks
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/grant-exception", ['rationale' => 'r.'])->assertStatus(409);

        [, $restriction2, $appeal2] = $this->submitted($owner, 'Lifted word');
        ContentRestriction::whereKey($restriction2->id)->update(['status' => 'lifted', 'lifted_at' => now()]);
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal2['id']}/grant-exception", ['rationale' => 'r.'])->assertStatus(409);
        $this->assertSame(0, ModerationException::count());
    }

    public function test_a_missing_key_refuses_the_grant_with_503_and_grants_nothing(): void
    {
        [, , $appeal] = $this->submitted($this->youth(), 'Keyless word');
        config(['moderation.hmac_keys' => '', 'moderation.hmac_current' => '']);
        app()->forgetInstance(ExceptionHasher::class);

        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/grant-exception", ['rationale' => 'r.'])
            ->assertStatus(503)->assertJsonPath('message', 'Exceptions cannot be granted right now. Please try again later.');
        $this->assertSame([0, 'pending'], [ModerationException::count(), ModerationAppeal::findOrFail($appeal['id'])->status]);
    }

    public function test_a_moderator_cannot_decide_their_own_appeal_but_another_can(): void
    {
        $self = $this->user('iaz_admin', 'youth');
        [, , $appeal] = $this->submitted($self, 'Own word');

        $this->actingAsFresh($self)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold")->assertForbidden();
        $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/grant-exception", ['rationale' => 'r.'])->assertForbidden();
        $this->assertSame('pending', ModerationAppeal::findOrFail($appeal['id'])->status);

        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold")->assertOk();
    }

    public function test_re_appeal_after_upheld_and_the_exception_ends_when_the_wording_changes(): void
    {
        $owner = $this->youth();
        [$entry, , $appeal] = $this->submitted($owner, 'Again word');
        $moderator = $this->user('iaz_admin');
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold")->assertOk();

        $again = $this->actingAsFresh($owner)->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated()->json('data');
        $this->assertSame('upheld', ModerationAppeal::findOrFail($appeal['id'])->status);
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$again['id']}/grant-exception", ['rationale' => 'On reflection, fine.'])->assertOk();
        $this->assertContains($entry->id, $this->visibleIds());

        $this->actingAsFresh($owner)->patchJson("/api/v1/me/talent/skills/{$entry->id}", ['custom_name' => 'Again word!'])->assertOk();
        $this->assertSame('ended', ModerationException::sole()->status);
        $this->assertNotContains($entry->id, $this->visibleIds(), 'still restricted: "again word" normalises to the same wording');
    }

    public function test_only_content_moderators_reach_the_queue_and_decisions(): void
    {
        [, , $appeal] = $this->submitted($this->youth(), 'Perm word');
        $this->freshRequestGuards();
        $this->flushSession();
        $this->getJson('/api/v1/admin/moderation/appeals')->assertUnauthorized();
        foreach (['iaz_catalogue_editor', 'iaz_staff', 'youth', 'client', 'employer'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->getJson('/api/v1/admin/moderation/appeals')->assertForbidden();
            $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold")->assertForbidden();
            $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/grant-exception", ['rationale' => 'r.'])->assertForbidden();
        }
        $this->assertSame('pending', ModerationAppeal::findOrFail($appeal['id'])->status);
    }
}
