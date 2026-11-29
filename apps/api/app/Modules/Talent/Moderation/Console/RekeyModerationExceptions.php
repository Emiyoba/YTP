<?php

namespace App\Modules\Talent\Moderation\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ModerationException;
use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Re-hashes ACTIVE moderation exceptions under the current HMAC key version
 * (D-077). Before rewriting, it verifies that the stored HMAC still matches
 * the entry's current exact wording under the exception's own key version.
 * Anything that cannot be verified (missing entry, unavailable key, mismatch)
 * is left untouched: it stays hidden from others (fail closed) and is
 * reported by id only. Idempotent and safe to repeat. Never prints wording.
 */
class RekeyModerationExceptions extends Command
{
    protected $signature = 'ytp:rekey-moderation-exceptions {--dry-run : Report what would change without writing}';

    protected $description = 'Re-hash active moderation exceptions under the current key version (verifies each first)';

    public function handle(ExceptionHasher $hasher, AuditLogger $audit): int
    {
        try {
            $current = $hasher->currentVersion();
        } catch (RuntimeException $e) {
            $this->error('No current moderation HMAC key is configured. Nothing was changed.');

            return self::FAILURE;
        }

        $rekeyed = 0;
        $alreadyCurrent = 0;
        $unverifiable = [];
        $ids = ModerationException::where('status', 'active')->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $hasher, $current, &$rekeyed, &$alreadyCurrent, &$unverifiable) {
                $exception = ModerationException::whereKey($id)->where('status', 'active')->lockForUpdate()->first();
                if ($exception === null) {
                    return;
                }
                if ($exception->hmac_key_version === $current) {
                    $alreadyCurrent++;

                    return;
                }
                $model = $exception->entry_type === 'skill' ? TalentSkill::class : TalentLanguage::class;
                $entry = $exception->entry_id ? $model::whereKey($exception->entry_id)->lockForUpdate()->first() : null;
                if ($entry === null || ! $hasher->verify($entry->custom_name, $exception->wording_hmac, $exception->hmac_key_version)) {
                    $unverifiable[] = $exception->id;

                    return;
                }
                if (! $this->option('dry-run')) {
                    $exception->update(['wording_hmac' => $hasher->hash($entry->custom_name, $current), 'hmac_key_version' => $current]);
                }
                $rekeyed++;
            });
        }

        $verb = $this->option('dry-run') ? 'Would re-key' : 'Re-keyed';
        $this->info("{$verb} {$rekeyed}; already current {$alreadyCurrent}; not verifiable (left unchanged, hidden from others) ".count($unverifiable).'.');
        foreach ($unverifiable as $id) {
            $this->line("  not verifiable: exception {$id}");
        }
        if ($rekeyed > 0 && ! $this->option('dry-run')) {
            $audit->record('moderation.exceptions_rekeyed', null, null, metadata: [
                'rekeyed' => $rekeyed, 'unverifiable' => count($unverifiable), 'key_version' => $current,
            ]);
        }

        return self::SUCCESS;
    }
}
