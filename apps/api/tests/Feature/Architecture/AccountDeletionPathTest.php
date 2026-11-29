<?php

namespace Tests\Feature\Architecture;

use App\Modules\Identity\Services\AccountDeletionService;
use Tests\Feature\Identity\AccountDeletionTest;
use Tests\TestCase;

/**
 * Checkpoint 4.3 P4b (D-078, D-080): AccountDeletionService is the only
 * application class that deletes users or sets the `ytp.account_deletion`
 * marker. The PostgreSQL guard enforces this at run time; this test catches a
 * new deletion path in review. The single exception is explicit, class-level
 * and backed by a behavioural test.
 */
class AccountDeletionPathTest extends TestCase
{
    private const SERVICE = 'app/Modules/Identity/Services/AccountDeletionService.php';

    private const MARKER = 'ytp.account_deletion';

    /**
     * User deletions in any common form: Eloquent, query builder, raw SQL,
     * truncation. Builder chains are matched within one line, so a query that
     * hands each user to the service (as the E2E command does) is not flagged.
     */
    private const DELETION = '/\bUser::[^;\n]*->(delete|forceDelete|truncate)\(|\$(user|owner|account|target|member)\w*->(delete|forceDelete)\(|DELETE\s+FROM\s+"?users\b|TRUNCATE\s+(TABLE\s+)?"?users\b|table\([\'"]users[\'"]\)[^;\n]*->(delete|truncate)\(/i';

    public function test_only_the_account_deletion_service_deletes_users_or_sets_the_marker(): void
    {
        $violations = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
            $source = (string) file_get_contents($file->getPathname());
            if ($relative !== self::SERVICE && (str_contains($source, self::MARKER) || preg_match(self::DELETION, $source))) {
                $violations[] = $relative;
            }
        }

        $this->assertSame([], $violations, 'Delete users only through AccountDeletionService (D-078).');
    }

    public function test_the_exception_is_real_and_has_a_behavioural_test(): void
    {
        $source = (string) file_get_contents(base_path(self::SERVICE));
        $this->assertTrue(class_exists(AccountDeletionService::class));
        $this->assertStringContainsString(self::MARKER, $source);
        $this->assertMatchesRegularExpression(self::DELETION, $source, 'the pattern must still recognise the service itself');
        $this->assertTrue(class_exists(AccountDeletionTest::class));
    }
}
