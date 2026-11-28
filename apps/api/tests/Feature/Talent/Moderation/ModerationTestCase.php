<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationException;
use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Support\Str;
use Tests\Feature\Talent\TalentTestCase;

/**
 * Helpers for checkpoint 4.3 tests. Appeals and exceptions are created
 * directly here until the appeal workflow (P3) exists.
 */
abstract class ModerationTestCase extends TalentTestCase
{
    protected function customSkill(User $owner, string $wording): TalentSkill
    {
        $skill = new TalentSkill(['custom_name' => $wording, 'proficiency' => 'intermediate']);
        $skill->forceFill(['user_id' => $owner->id])->save();

        return $skill;
    }

    protected function customLanguage(User $owner, string $wording): TalentLanguage
    {
        $language = new TalentLanguage(['custom_name' => $wording, 'level' => 'fluent', 'written' => 'none']);
        $language->forceFill(['user_id' => $owner->id])->save();

        return $language;
    }

    protected function restriction(string $wording, string $kind = 'skill', string $reason = 'abusive'): ContentRestriction
    {
        return ContentRestriction::create([
            'kind' => $kind, 'term_key' => TermKey::of($wording), 'reason' => $reason,
            'status' => 'active', 'restricted_at' => now(),
        ]);
    }

    protected function appeal(TalentSkill|TalentLanguage $entry, ContentRestriction $restriction, string $status = 'pending'): ModerationAppeal
    {
        return ModerationAppeal::create([
            'case_reference' => 'MOD-'.Str::upper(Str::random(6)),
            'user_id' => $entry->user_id,
            'entry_type' => $entry instanceof TalentSkill ? 'skill' : 'language',
            'entry_id' => $entry->id,
            'restriction_id' => $restriction->id,
            'wording' => $entry->custom_name,
            'term_key' => $entry->custom_key,
            'status' => $status,
            'decided_at' => in_array($status, ['upheld', 'exception_granted'], true) ? now() : null,
        ]);
    }

    /** An active exception for the entry's wording (or a given wording/version). */
    protected function exception(TalentSkill|TalentLanguage $entry, ContentRestriction $restriction, ?string $wording = null, string $version = 'v1'): ModerationException
    {
        $appeal = $this->appeal($entry, $restriction, 'exception_granted');

        return ModerationException::create([
            'appeal_id' => $appeal->id,
            'restriction_id' => $restriction->id,
            'entry_type' => $appeal->entry_type,
            'entry_id' => $entry->id,
            'wording_hmac' => app(ExceptionHasher::class)->hash($wording ?? $entry->custom_name, $version),
            'hmac_key_version' => $version,
            'rationale' => 'Legitimate in context.',
            'granted_at' => now(),
            'status' => 'active',
        ]);
    }
}
