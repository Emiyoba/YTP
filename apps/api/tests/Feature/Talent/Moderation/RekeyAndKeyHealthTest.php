<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use App\Modules\Talent\Moderation\Services\TalentContentVisibility;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Checkpoint 4.3 P3: key rotation and the key health check (D-077; P3 decision 1). */
class RekeyAndKeyHealthTest extends ModerationTestCase
{
    private function useKeys(string $current, string $keys = 'v1:dGVzdC1vbmx5LW1vZGVyYXRpb24ta2V5LW5vdC1zZWNyZXQtMDE=,v2:dGVzdC1vbmx5LW1vZGVyYXRpb24ta2V5LW5vdC1zZWNyZXQtMDI='): void
    {
        config(['moderation.hmac_keys' => $keys, 'moderation.hmac_current' => $current]);
        app()->forgetInstance(ExceptionHasher::class);
        app()->forgetInstance(TalentContentVisibility::class);
    }

    private function visible(): array
    {
        return app(TalentContentVisibility::class)->visibleToOthers(TalentSkill::query())->pluck('id')->all();
    }

    public function test_rekeying_verifies_first_moves_to_the_current_key_and_is_idempotent(): void
    {
        $restriction = $this->restriction('Rotate word');
        $good = $this->customSkill($this->youth(), 'Rotate word');
        $goodException = $this->exception($good, $restriction, null, 'v1');
        $stale = $this->customSkill($this->youth(), 'Rotate word');
        $staleException = $this->exception($stale, $restriction, 'Another wording', 'v1'); // HMAC no longer matches

        $this->useKeys('v2');
        $this->assertSame(0, Artisan::call('ytp:rekey-moderation-exceptions'));
        $output = Artisan::output();
        $this->assertStringContainsString('Re-keyed 1; already current 0; not verifiable (left unchanged, hidden from others) 1.', $output);
        $this->assertStringContainsString($staleException->id, $output);
        $this->assertStringNotContainsString('Rotate word', $output);
        $this->assertStringNotContainsString('Another wording', $output);

        $this->assertSame('v2', $goodException->fresh()->hmac_key_version);
        $this->assertSame(app(ExceptionHasher::class)->hash('Rotate word', 'v2'), $goodException->fresh()->wording_hmac);
        $this->assertSame('v1', $staleException->fresh()->hmac_key_version, 'unverifiable rows are left unchanged');
        $this->assertSame([$good->id], $this->visible());

        // Old key removed: the re-keyed exception still matches; nothing else becomes visible.
        $this->useKeys('v2', 'v2:dGVzdC1vbmx5LW1vZGVyYXRpb24ta2V5LW5vdC1zZWNyZXQtMDI=');
        $this->assertSame([$good->id], $this->visible());

        $this->assertSame(0, Artisan::call('ytp:rekey-moderation-exceptions'));
        $this->assertStringContainsString('Re-keyed 0; already current 1;', Artisan::output());
        $this->assertSame(1, AuditLog::where('action', 'moderation.exceptions_rekeyed')->count());
        $this->assertStringNotContainsString('Rotate', json_encode(AuditLog::where('action', 'moderation.exceptions_rekeyed')->sole()->toArray()));
    }

    public function test_dry_run_changes_nothing_and_no_current_key_fails_safely(): void
    {
        $exception = $this->exception($this->customSkill($this->youth(), 'Dry word'), $this->restriction('Dry word'));
        $this->useKeys('v2');
        Artisan::call('ytp:rekey-moderation-exceptions', ['--dry-run' => true]);
        $this->assertStringContainsString('Would re-key 1', Artisan::output());
        $this->assertSame('v1', $exception->fresh()->hmac_key_version);

        $this->useKeys('v9');
        $this->assertSame(1, Artisan::call('ytp:rekey-moderation-exceptions'));
        $this->assertSame('v1', $exception->fresh()->hmac_key_version);
    }

    public function test_the_health_check_lists_unavailable_key_versions_by_id_only(): void
    {
        $entry = $this->customSkill($this->youth(), 'Health word');
        $exception = $this->exception($entry, $this->restriction('Health word'), null, 'v2');
        $this->assertSame(0, Artisan::call('ytp:moderation-key-health'));

        $this->useKeys('v1', 'v1:dGVzdC1vbmx5LW1vZGVyYXRpb24ta2V5LW5vdC1zZWNyZXQtMDE=');
        $this->assertSame(1, Artisan::call('ytp:moderation-key-health'));
        $output = Artisan::output();
        $this->assertStringContainsString("exception {$exception->id}: key version v2 unavailable", $output);
        $this->assertStringNotContainsString('Health word', $output);
        $this->assertSame([], $this->visible(), 'fails closed while the key is missing');
        $this->assertSame(1, DB::table('moderation_exceptions')->where('status', 'active')->count(), 'nothing is deleted');
    }
}
