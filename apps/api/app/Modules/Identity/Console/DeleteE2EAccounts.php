<?php

namespace App\Modules\Identity\Console;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use Illuminate\Console\Command;

/**
 * Deletes accounts created by end-to-end test runs: ONLY emails ending
 * exactly in "@e2e.ytp.test" (reserved test domain), each through
 * AccountDeletionService. Refuses to run in production (D-080). Prints a
 * count only, never personal data.
 */
class DeleteE2EAccounts extends Command
{
    public const DOMAIN = 'e2e.ytp.test';

    protected $signature = 'ytp:delete-e2e-accounts';

    protected $description = 'Delete end-to-end test accounts (@e2e.ytp.test only) through the account deletion service';

    public function handle(AccountDeletionService $deletion): int
    {
        if ($this->laravel->environment('production')) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        $deleted = 0;
        User::query()->whereRaw('lower(email) like ?', ['%@'.self::DOMAIN])->orderBy('id')->each(function (User $user) use ($deletion, &$deleted) {
            // Exact suffix check in PHP as well (defence in depth).
            if (str_ends_with(mb_strtolower($user->email), '@'.self::DOMAIN)) {
                $deletion->delete($user);
                $deleted++;
            }
        });
        $this->line("deleted {$deleted}");

        return self::SUCCESS;
    }
}
