<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function entry(): AuditLog
    {
        $user = User::factory()->create();

        return app(AuditLogger::class)->record('test.event', $user, $user, ['a' => 1], ['a' => 2], ['k' => 'v']);
    }

    public function test_records_actor_subject_changes_and_request_context(): void
    {
        $log = $this->entry()->fresh();

        $this->assertSame('test.event', $log->action);
        $this->assertSame('User', $log->subject_type);
        $this->assertSame($log->actor_id, $log->subject_id);
        $this->assertSame(['a' => 1], $log->before);
        $this->assertSame(['a' => 2], $log->after);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertNotNull($log->created_at);
    }

    public function test_model_refuses_updates_and_deletes(): void
    {
        $log = $this->entry();

        try {
            $log->update(['action' => 'tampered']);
            $this->fail('Update was allowed');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    /** @return array<string, array{string}> */
    public static function rawStatements(): array
    {
        return [
            'update' => ["update audit_logs set action = 'tampered'"],
            'delete' => ['delete from audit_logs'],
            'truncate' => ['truncate audit_logs'],
        ];
    }

    #[DataProvider('rawStatements')]
    public function test_database_trigger_blocks_changes_even_with_raw_sql(string $sql): void
    {
        $this->entry();

        try {
            // Savepoint, so the failed statement does not poison the test transaction.
            DB::transaction(fn () => DB::statement($sql));
            $this->fail("Raw SQL was allowed: {$sql}");
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        $this->assertSame(1, AuditLog::where('action', 'test.event')->count());
    }
}
