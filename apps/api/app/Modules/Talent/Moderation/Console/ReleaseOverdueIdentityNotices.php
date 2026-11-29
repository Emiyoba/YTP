<?php

namespace App\Modules\Talent\Moderation\Console;

use App\Modules\Talent\Moderation\Services\IdentityNoticeReleaser;
use Illuminate\Console\Command;

/**
 * Releases delayed identity-access notices whose 30-day review deadline has
 * passed without renewal (rule 16, D-075 item 13). Scheduled every five
 * minutes; idempotent (see IdentityNoticeReleaser). Prints counts only.
 */
class ReleaseOverdueIdentityNotices extends Command
{
    protected $signature = 'ytp:release-overdue-identity-notices';

    protected $description = 'Release delayed identity-access notices whose review deadline has passed (idempotent)';

    public function handle(IdentityNoticeReleaser $releaser): int
    {
        $this->info('Released '.$releaser->releaseDue().' overdue identity notice(s).');

        return self::SUCCESS;
    }
}
