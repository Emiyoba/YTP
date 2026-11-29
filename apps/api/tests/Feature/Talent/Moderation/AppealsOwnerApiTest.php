<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use Illuminate\Support\Facades\DB;

/** Checkpoint 4.3 P3: the owner's appeals (M2_PLAN §1c rules 4, 7, 17; P3 decisions). */
class AppealsOwnerApiTest extends ModerationTestCase
{
    public function test_an_owner_appeals_a_hidden_entry_and_sees_only_owner_information(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Flagged word');
        $this->restriction('Flagged word', 'skill', 'sexually_explicit');
        $this->actingAs($owner);

        $res = $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal", ['message' => "It's a\u{0007} term in my trade."])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.wording', 'Flagged word')
            ->assertJsonPath('data.message', "It's a term in my trade.");
        $this->assertMatchesRegularExpression('/^MOD-[2-9A-HJ-NP-Z]{6}$/', $res->json('data.case_reference'));
        foreach (['reason', 'internal_note', 'decided_by', 'user_id', 'restriction'] as $field) {
            $this->assertArrayNotHasKey($field, $res->json('data'));
        }
        $this->assertStringNotContainsString('sexually', $res->getContent());

        $skills = $this->getJson('/api/v1/me/talent/skills')->json('data.0.moderation');
        $this->assertSame(['hidden_from_others' => true, 'exception' => false], ['hidden_from_others' => $skills['hidden_from_others'], 'exception' => $skills['exception']]);
        $this->assertSame(['status' => 'pending', 'case_reference' => $res->json('data.case_reference'), 'decision_note_for_owner' => null], $skills['appeal']);

        $this->getJson('/api/v1/me/moderation/appeals')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('daily_limit', 10);
        $this->assertSame(1, AuditLog::where('action', 'talent.appeal_submitted')->count());
        $this->assertStringNotContainsString('trade', json_encode(AuditLog::where('action', 'talent.appeal_submitted')->sole()->toArray()));
    }

    public function test_only_hidden_custom_entries_can_be_appealed(): void
    {
        $owner = $this->youth();
        $this->actingAs($owner);
        $unrestricted = $this->customSkill($owner, 'Fine word');
        $this->postJson("/api/v1/me/talent/skills/{$unrestricted->id}/appeal")->assertUnprocessable()->assertJsonValidationErrors('entry');

        $catalogue = $this->postJson('/api/v1/me/talent/skills', ['skill_id' => Skill::where('slug', 'python')->value('id'), 'proficiency' => 'beginner'])->json('data.id');
        $this->postJson("/api/v1/me/talent/skills/{$catalogue}/appeal")->assertUnprocessable();

        $excepted = $this->customSkill($owner, 'Allowed word');
        $this->exception($excepted, $this->restriction('Allowed word'));
        $this->postJson("/api/v1/me/talent/skills/{$excepted->id}/appeal")->assertUnprocessable();

        $language = $this->customLanguage($owner, 'Hidden tongue');
        $this->restriction('Hidden tongue', 'language');
        $this->postJson("/api/v1/me/talent/languages/{$language->id}/appeal")->assertCreated()->assertJsonPath('data.entry_type', 'language');
    }

    public function test_other_peoples_entries_and_appeals_are_404_and_references_grant_nothing(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Mine word');
        $this->restriction('Mine word');
        $appeal = $this->actingAs($owner)->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->json('data');

        $this->actingAsFresh($this->youth());
        $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertNotFound();
        $this->postJson("/api/v1/me/moderation/appeals/{$appeal['id']}/withdraw")->assertNotFound();
        $this->getJson('/api/v1/me/moderation/appeals')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/me/moderation/appeals/{$appeal['case_reference']}/withdraw")->assertNotFound();
        $this->assertSame('pending', ModerationAppeal::findOrFail($appeal['id'])->status);
    }

    public function test_one_pending_appeal_per_entry_and_withdrawal(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Once word');
        $this->restriction('Once word');
        $this->actingAs($owner);
        $id = $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertUnprocessable()->assertJsonValidationErrors('entry');

        $this->postJson("/api/v1/me/moderation/appeals/{$id}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->postJson("/api/v1/me/moderation/appeals/{$id}/withdraw")->assertStatus(409);
        $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated();
        $this->assertSame(1, AuditLog::where('action', 'talent.appeal_withdrawn')->count());
    }

    public function test_the_rolling_limit_counts_every_submission_and_returns_a_retry_time(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Limit word');
        $this->restriction('Limit word');
        $this->actingAs($owner);
        $this->travelTo(now()->subHours(23));
        $first = $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/me/moderation/appeals/{$first}/withdraw")->assertOk();
        $this->travelBack();

        // Withdraw and edit-supersede cycles still count towards the limit.
        for ($i = 2; $i <= 10; $i++) {
            $this->resetRateLimits();
            $id = $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated()->json('data.id');
            $i % 2 === 0
                ? $this->postJson("/api/v1/me/moderation/appeals/{$id}/withdraw")->assertOk()
                : DB::table('moderation_appeals')->where('id', $id)->update(['status' => 'superseded']);
        }
        $this->resetRateLimits();
        $res = $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertStatus(429)
            ->assertJsonPath('message', 'You can request up to 10 reviews in any 24 hours.');
        $retry = (int) $res->headers->get('Retry-After');
        $this->assertGreaterThan(3000, $retry);
        $this->assertLessThanOrEqual(3600, $retry);
        $this->assertNotEmpty($res->json('retry_at'));
        $this->assertSame(10, ModerationAppeal::where('user_id', $owner->id)->count());

        // After the oldest leaves the window, one more is allowed.
        $this->travel(61)->minutes();
        $this->resetRateLimits();
        $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated();
    }

    public function test_guests_and_other_roles_are_refused(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Guard word');
        $this->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertUnauthorized();
        $this->getJson('/api/v1/me/moderation/appeals')->assertUnauthorized();
        foreach (['iaz_catalogue_editor', 'iaz_staff', 'iaz_admin', 'client'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->getJson('/api/v1/me/moderation/appeals')->assertForbidden();
        }
        $this->actingAsFresh(User::factory()->unverified()->withRoles('youth')->create());
        $this->getJson('/api/v1/me/moderation/appeals')->assertForbidden();
        $this->assertSame(0, ContentRestriction::count());
    }
}
