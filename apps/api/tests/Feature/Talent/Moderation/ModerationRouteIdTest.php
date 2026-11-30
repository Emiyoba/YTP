<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The moderator routes that take an appeal or identity-notice id accept only a
 * UUID (Stage 4 closure; the P3/P4 follow-up in M2_PLAN §1c). A malformed id
 * never reaches the database: it is 404, not a server error, and changes
 * nothing. Bodies are valid so the request would otherwise reach the lookup.
 */
class ModerationRouteIdTest extends ModerationTestCase
{
    private const BASE = '/api/v1/admin/moderation';

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function routes(): array
    {
        return [
            'uphold' => ['appeals/%s/uphold', []],
            'grant-exception' => ['appeals/%s/grant-exception', ['rationale' => 'A legitimate business name.']],
            'reveal-identity' => ['appeals/%s/reveal-identity', ['reason' => 'Needed to act on a credible safety report.']],
            'renew' => ['identity-notices/%s/renew', ['basis' => 'legal', 'justification' => 'Order still in force.']],
            'release' => ['identity-notices/%s/release', []],
        ];
    }

    /** @return list<string> */
    private static function malformed(): array
    {
        return [
            'not-a-uuid',
            'zzzzzzzz-zzzz-zzzz-zzzz-zzzzzzzzzzzz', // right length and shape, not hex
            '00000000-0000-0000-0000-0000000000000', // one character too long
            "00000000-0000-0000-0000-00000000000'", // quote in the last place
        ];
    }

    #[DataProvider('routes')]
    public function test_malformed_ids_are_404_and_change_nothing(string $path, array $body): void
    {
        $moderator = $this->user('super_admin');
        $before = [AuditLog::count(), ModerationAppeal::count(), ModerationIdentityAccess::count()];

        foreach (self::malformed() as $id) {
            $this->actingAs($moderator)->postJson(self::BASE.'/'.sprintf($path, rawurlencode($id)), $body)
                ->assertNotFound();
        }

        $this->assertSame($before, [AuditLog::count(), ModerationAppeal::count(), ModerationIdentityAccess::count()]);
    }

    #[DataProvider('routes')]
    public function test_well_formed_unknown_ids_keep_their_existing_responses(string $path, array $body): void
    {
        $url = self::BASE.'/'.sprintf($path, '00000000-0000-0000-0000-000000000000');

        $this->postJson($url, $body)->assertUnauthorized();
        $this->actingAs($this->user('youth'))->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->user('iaz_catalogue_editor'))->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->user('super_admin'))->postJson($url, $body)->assertNotFound();
        $this->actingAs($this->user('iaz_admin'))->postJson($url, $body)->assertNotFound();
    }
}
