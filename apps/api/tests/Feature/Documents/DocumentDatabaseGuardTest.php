<?php

namespace Tests\Feature\Documents;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The database itself enforces the document rules (migration 600100), so a bug
 * or a direct query cannot make a document usable or destroy its history.
 */
class DocumentDatabaseGuardTest extends DocumentsTestCase
{
    // The exact refusals defined by migration 600100 (trigger messages and constraint names).
    private const TOMBSTONES_ONLY = 'Documents are kept as tombstones, not deleted (D-039).';

    private const IDENTITY_FIXED = "A document's identity, type and size cannot change.";

    private const RESTORE_REFUSED = 'A deleted document cannot be restored.';

    private const KEY_CLEAR_ONLY = "A document's storage key can only be cleared.";

    private const OWNER_WITH_TOMBSTONE = "A document's owner can only be removed with its tombstone.";

    private const NAME_HASH_FIXED = "A document's name and hash cannot change.";

    private const NO_TRUNCATE = 'Documents cannot be truncated (D-039).';

    private const INFECTED_OR_DELETED_KEEP_NO_FILE = 'violates check constraint "documents_check_6"';

    private const CLEAN_NEEDS_SCAN_TIME = 'violates check constraint "documents_check_7"';

    private const OWNER_FOREIGN_KEY = 'violates RESTRICT setting of foreign key constraint "documents_user_id_foreign"';

    /** Asserts the database refuses the statement with exactly the expected rule. */
    private function refused(string $expected, callable $statement): void
    {
        try {
            DB::transaction(fn () => $statement());
            $this->fail("Expected the database to refuse this change with: {$expected}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    private static function transitionRefused(string $from, string $to): string
    {
        return "Scan status cannot move from {$from} to {$to} (D-038).";
    }

    /** @return array<string, array{string, string}> */
    public static function forbiddenTransitions(): array
    {
        return [
            'clean to pending' => ['clean', 'pending'],
            'clean to failed' => ['clean', 'failed'],
            'clean to infected' => ['clean', 'infected'],
            'infected to clean' => ['infected', 'clean'],
            'infected to pending' => ['infected', 'pending'],
            'infected to failed' => ['infected', 'failed'],
        ];
    }

    #[DataProvider('forbiddenTransitions')]
    public function test_clean_and_infected_are_final(string $from, string $to): void
    {
        $attributes = ['scan_status' => $from, 'scanned_at' => now()];
        if ($from === 'infected') {
            $attributes['storage_key'] = null;
        }
        $document = $this->document($this->youth(), $attributes);

        $this->refused(self::transitionRefused($from, $to),
            fn () => DB::table('documents')->where('id', $document->id)->update(['scan_status' => $to, 'scanned_at' => now()]));
    }

    public function test_the_allowed_transitions_work(): void
    {
        $document = $this->document($this->youth());

        DB::table('documents')->where('id', $document->id)->update(['scan_status' => 'failed']);
        DB::table('documents')->where('id', $document->id)->update(['scan_status' => 'pending']);
        DB::table('documents')->where('id', $document->id)->update(['scan_status' => 'clean', 'scanned_at' => now()]);

        $this->assertSame('clean', $document->fresh()->scan_status);
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function otherAllowedTransitions(): array
    {
        return [
            // An infected document keeps no file, and every verdict carries its scan time.
            'pending to infected' => ['pending', 'infected', ['storage_key' => null, 'threat_name' => 'Win.Test.EICAR_HDB-1']],
            'failed to clean' => ['failed', 'clean', []],
            'failed to infected' => ['failed', 'infected', ['storage_key' => null, 'threat_name' => 'Win.Test.EICAR_HDB-1']],
        ];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('otherAllowedTransitions')]
    public function test_the_other_allowed_transitions_work(string $from, string $to, array $fields): void
    {
        $document = $this->document($this->youth(), ['scan_status' => $from]);

        DB::table('documents')->where('id', $document->id)->update(['scan_status' => $to, 'scanned_at' => now()] + $fields);

        $fresh = $document->fresh();
        $this->assertSame($to, $fresh->scan_status);
        $this->assertNotNull($fresh->scanned_at);
        if ($to === 'infected') {
            $this->assertNull($fresh->storage_key);
            $this->assertSame('Win.Test.EICAR_HDB-1', $fresh->threat_name);
        }
    }

    public function test_a_final_scan_result_cannot_be_rewritten(): void
    {
        $owner = $this->youth();
        $clean = $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'scanner_version' => 'ClamAV 1.5.5']);
        $infected = $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now(), 'scanner_version' => 'ClamAV 1.5.5',
            'threat_name' => 'Win.Test.EICAR_HDB-1', 'storage_key' => null]);

        foreach ([$clean, $infected] as $document) {
            foreach ([['scanned_at' => now()->subYear()], ['scanned_at' => null], ['scanner_version' => 'ClamAV 0.1'],
                ['scanner_version' => null], ['threat_name' => 'Other.Threat'], ['threat_name' => null]] as $change) {
                if ($change === ['threat_name' => null] && $document->threat_name === null) {
                    continue; // no change
                }
                try {
                    DB::transaction(fn () => DB::table('documents')->where('id', $document->id)->update($change));
                    $this->fail('Expected the database to refuse changing '.array_key_first($change).' on a '.$document->scan_status.' document.');
                } catch (QueryException $e) {
                    $this->assertStringContainsString('A final scan result cannot change', $e->getMessage());
                }
            }
        }

        // What a final document may still go through: deletion and account deletion (tombstones).
        DB::table('documents')->where('id', $clean->id)->update(['deleted_at' => now(), 'storage_key' => null]);
        DB::table('documents')->where('id', $infected->id)->update([
            'user_id' => null, 'original_name' => null, 'sha256' => null, 'deleted_at' => now(),
        ]);
        $this->assertSame('Win.Test.EICAR_HDB-1', $infected->fresh()->threat_name);
        $this->assertSame('ClamAV 1.5.5', $clean->fresh()->scanner_version);
    }

    public function test_identity_type_size_name_and_hash_cannot_change(): void
    {
        $document = $this->document($this->youth());

        foreach ([
            [['size_bytes' => 10], self::IDENTITY_FIXED],
            [['mime_type' => 'image/png'], self::IDENTITY_FIXED],
            [['extension' => 'png'], self::IDENTITY_FIXED],
            [['purpose' => 'cv'], self::IDENTITY_FIXED],
            [['created_at' => now()->subYear()], self::IDENTITY_FIXED],
            [['original_name' => 'renamed.pdf'], self::NAME_HASH_FIXED],
            [['sha256' => str_repeat('a', 64)], self::NAME_HASH_FIXED],
        ] as [$change, $expected]) {
            $this->refused($expected, fn () => DB::table('documents')->where('id', $document->id)->update($change));
        }
    }

    public function test_a_clean_document_needs_a_scan_time_and_an_infected_one_keeps_no_file(): void
    {
        $document = $this->document($this->youth());

        $this->refused(self::CLEAN_NEEDS_SCAN_TIME,
            fn () => DB::table('documents')->where('id', $document->id)->update(['scan_status' => 'clean']));
        $this->refused(self::INFECTED_OR_DELETED_KEEP_NO_FILE,
            fn () => DB::table('documents')->where('id', $document->id)->update(['scan_status' => 'infected', 'scanned_at' => now()]));
    }

    public function test_storage_keys_can_only_be_cleared_and_deletions_never_undone(): void
    {
        $document = $this->document($this->youth());

        $this->refused(self::KEY_CLEAR_ONLY,
            fn () => DB::table('documents')->where('id', $document->id)->update(['storage_key' => 'users/elsewhere']));
        DB::table('documents')->where('id', $document->id)->update(['deleted_at' => now(), 'storage_key' => null]);
        $this->refused(self::RESTORE_REFUSED,
            fn () => DB::table('documents')->where('id', $document->id)->update(['deleted_at' => null]));
    }

    public function test_the_owner_is_removed_only_together_with_name_hash_and_file(): void
    {
        $document = $this->document($this->youth());

        $this->refused(self::OWNER_WITH_TOMBSTONE,
            fn () => DB::table('documents')->where('id', $document->id)->update(['user_id' => null]));
        $this->refused(self::OWNER_WITH_TOMBSTONE,
            fn () => DB::table('documents')->where('id', $document->id)->update(['user_id' => $this->youth()->id]));
        DB::table('documents')->where('id', $document->id)->update([
            'user_id' => null, 'original_name' => null, 'sha256' => null, 'storage_key' => null, 'deleted_at' => now(),
        ]);
        $this->assertNull($document->fresh()->user_id);
    }

    public function test_documents_are_kept_as_tombstones_and_never_deleted_or_truncated(): void
    {
        $owner = $this->youth();
        $scanned = $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        $attempted = $this->document($owner, ['scan_attempts' => 1]);
        $tombstone = $this->document($owner, ['deleted_at' => now(), 'storage_key' => null]);
        $reservation = $this->document($owner);

        foreach ([$scanned, $attempted, $tombstone] as $document) {
            $this->refused(self::TOMBSTONES_ONLY, fn () => DB::table('documents')->where('id', $document->id)->delete());
        }
        $this->refused(self::NO_TRUNCATE, fn () => DB::statement('TRUNCATE documents CASCADE'));

        // Only an unscanned reservation (an upload whose storage write failed) may be removed.
        DB::table('documents')->where('id', $reservation->id)->delete();
        $this->assertNull(Document::find($reservation->id));
    }

    public function test_an_account_with_documents_cannot_be_deleted_without_tombstoning_them(): void
    {
        $owner = $this->youth();
        $this->document($owner);

        $this->refused(self::OWNER_FOREIGN_KEY, function () use ($owner) {
            DB::selectOne("SELECT set_config('ytp.account_deletion', ?, true)", [(string) $owner->id]);
            DB::table('users')->where('id', $owner->id)->delete();
        });
        $this->assertNotNull($owner->fresh());
    }
}
