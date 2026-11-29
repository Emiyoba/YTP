<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use App\Modules\Talent\Moderation\Services\TalentContentVisibility;

/**
 * Checkpoint 4.3 P2: the two-step visibility filter, owner status and the
 * edit/link/delete lifecycle (M2_PLAN §1c rules 1, 3, 4, 6; D-077).
 */
class VisibilityAndLifecycleTest extends ModerationTestCase
{
    private function visibleNames(string $model = TalentSkill::class): array
    {
        return app(TalentContentVisibility::class)->visibleToOthers($model::query())
            ->map(fn ($e) => $e->custom_name ?? $e->skill?->name ?? $e->language?->name)->sort()->values()->all();
    }

    public function test_exact_wording_only_custom_entries_only_and_both_kinds(): void
    {
        $owner = $this->youth();
        $this->customSkill($owner, 'Rude word');
        $this->customSkill($this->youth(), 'RUDE   word'); // same normalised wording, another owner
        $this->customSkill($owner, 'Rude wordsmithing');     // contains it: not affected
        $this->customSkill($owner, 'Not rude');
        $catalogue = new TalentSkill(['skill_id' => Skill::where('slug', 'python')->value('id'), 'proficiency' => 'expert']);
        $catalogue->forceFill(['user_id' => $owner->id])->save();
        $this->customLanguage($owner, 'Rude word');
        $this->restriction('rude word');

        $this->assertSame(['Not rude', 'Python', 'Rude wordsmithing'], $this->visibleNames());
        $this->assertSame(['Rude word'], $this->visibleNames(TalentLanguage::class), 'a skill restriction never affects languages');
        $this->restriction('rude word', 'language');
        $this->assertSame([], $this->visibleNames(TalentLanguage::class));
    }

    public function test_an_exception_shows_one_entry_only_and_is_verified_by_hmac(): void
    {
        $restriction = $this->restriction('Context word');
        $mine = $this->customSkill($this->youth(), 'Context word');
        $other = $this->customSkill($this->youth(), 'Context word');
        $this->exception($mine, $restriction);

        $visible = app(TalentContentVisibility::class)->visibleToOthers(TalentSkill::query())->pluck('id')->all();
        $this->assertSame([$mine->id], $visible, 'the exception never affects other users\' entries');
    }

    public function test_hmac_mismatch_missing_key_and_older_restrictions_all_fail_closed(): void
    {
        $owner = $this->youth();
        $restriction = $this->restriction('Edge word');
        $entry = $this->customSkill($owner, 'Edge word');

        $exception = $this->exception($entry, $restriction, 'Some other wording');
        $this->assertSame([], $this->visibleNames(), 'HMAC of a different wording');
        $exception->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => 'wording_changed']);

        $exception = $this->exception($entry, $restriction, null, 'v2');
        $this->assertSame(['Edge word'], $this->visibleNames(), 'key v2 still available');
        config(['moderation.hmac_keys' => 'v1:'.base64_encode(str_repeat('k', 32))]);
        app()->forgetInstance(ExceptionHasher::class);
        app()->forgetInstance(TalentContentVisibility::class);
        $this->assertSame([], $this->visibleNames(), 'missing key version fails closed');
        $this->assertTrue(app(TalentContentVisibility::class)->ownerStatus($entry)['hidden_from_others']);
    }

    public function test_an_exception_under_a_lifted_restriction_never_overrides_a_new_one(): void
    {
        $entry = $this->customSkill($this->youth(), 'Again word');
        $old = $this->restriction('Again word');
        $exception = $this->exception($entry, $old);
        $old->update(['status' => 'lifted', 'lifted_at' => now()]);
        // Simulate an exception that was (wrongly) left active under the old restriction.
        $this->restriction('Again word');

        $this->assertSame([], $this->visibleNames());
        $this->assertSame('active', $exception->fresh()->status);
    }

    public function test_the_owner_always_sees_their_entries_with_status_but_never_the_reason(): void
    {
        $owner = $this->youth();
        $this->customSkill($owner, 'Hidden word');
        $this->customSkill($owner, 'Fine word');
        $this->restriction('Hidden word', 'skill', 'sexually_explicit');

        $this->actingAs($owner);
        $res = $this->getJson('/api/v1/me/talent/skills')->assertOk()->assertJsonCount(2, 'data');
        $byName = collect($res->json('data'))->keyBy('name');
        $this->assertSame(['hidden_from_others' => true, 'exception' => false, 'appeal' => null], $byName['Hidden word']['moderation']);
        $this->assertSame(['hidden_from_others' => false, 'exception' => false, 'appeal' => null], $byName['Fine word']['moderation']);
        $this->assertStringNotContainsString('sexually', $res->getContent());
        $this->assertStringNotContainsString('reason', $res->getContent());
    }

    public function test_editing_or_linking_supersedes_appeals_and_ends_exceptions(): void
    {
        $owner = $this->youth();
        $restriction = $this->restriction('Edit word');
        $entry = $this->customSkill($owner, 'Edit word');
        $pending = $this->appeal($entry, $restriction);
        $this->actingAs($owner);
        $this->patchJson("/api/v1/me/talent/skills/{$entry->id}", ['custom_name' => 'Edit Word'])->assertOk(); // case change = new wording
        $this->assertSame('superseded', $pending->fresh()->status);

        $other = $this->customSkill($owner, 'MS Excel');
        $exception = $this->exception($other, $this->restriction('MS Excel'));
        $this->patchJson("/api/v1/me/talent/skills/{$other->id}", ['skill_id' => Skill::where('slug', 'microsoft-excel')->value('id')])->assertOk();
        $this->assertSame(['ended', 'wording_changed'], [$exception->fresh()->status, $exception->fresh()->end_reason]);

        // Other fields do not affect moderation records.
        $third = $this->customSkill($owner, 'Third word');
        $exception3 = $this->exception($third, $this->restriction('Third word'));
        $this->patchJson("/api/v1/me/talent/skills/{$third->id}", ['proficiency' => 'expert'])->assertOk();
        $this->assertSame('active', $exception3->fresh()->status);
    }

    public function test_deleting_withdraws_appeals_ends_exceptions_and_keeps_the_records(): void
    {
        $owner = $this->youth();
        $restriction = $this->restriction('Delete word');
        $entry = $this->customLanguage($owner, 'Delete word');
        $restrictionLang = $this->restriction('Delete word', 'language');
        $pending = $this->appeal($entry, $restrictionLang);
        $this->actingAs($owner);
        $this->deleteJson("/api/v1/me/talent/languages/{$entry->id}")->assertNoContent();

        $this->assertSame(['withdrawn', null], [$pending->fresh()->status, $pending->fresh()->entry_id]);
        $this->assertNotNull($restriction->fresh());
    }
}
