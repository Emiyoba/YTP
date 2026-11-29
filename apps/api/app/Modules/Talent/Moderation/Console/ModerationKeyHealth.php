<?php

namespace App\Modules\Talent\Moderation\Console;

use App\Modules\Talent\Moderation\Models\ModerationException;
use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Health check for moderation HMAC keys (D-077). Lists active exceptions whose
 * key version is unavailable (they are failing closed: hidden from others) by
 * id and version ONLY, never wording. Exit code 1 if anything needs action.
 */
class ModerationKeyHealth extends Command
{
    protected $signature = 'ytp:moderation-key-health';

    protected $description = 'Report moderation exceptions whose HMAC key version is unavailable (ids and versions only)';

    public function handle(ExceptionHasher $hasher): int
    {
        $healthy = true;
        try {
            $this->info('Current key version: '.$hasher->currentVersion());
        } catch (RuntimeException) {
            $this->error('No current moderation HMAC key is configured: new exceptions cannot be granted.');
            $healthy = false;
        }
        $this->line('Available versions: '.(implode(', ', $hasher->availableVersions()) ?: 'none'));

        $affected = ModerationException::where('status', 'active')->whereNotIn('hmac_key_version', $hasher->availableVersions() ?: ['__none__'])
            ->orderBy('granted_at')->get(['id', 'hmac_key_version']);
        foreach ($affected as $e) {
            $this->warn("  exception {$e->id}: key version {$e->hmac_key_version} unavailable (hidden from others until restored or re-granted)");
        }
        $this->line('Active exceptions with an unavailable key: '.$affected->count());

        return $healthy && $affected->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}
