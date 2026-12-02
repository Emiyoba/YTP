<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Uploads (M2_PLAN §1e, D-039, D-088 item 6): accepted types only, quota
 * reserved before storage, file stored privately, scan queued, audit without
 * file names or hashes.
 */
class DocumentUploadTest extends DocumentsTestCase
{
    private const URL = '/api/v1/me/documents';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @return array<string, array{string, string}> */
    public static function acceptedFiles(): array
    {
        return ['pdf' => ['report.pdf', 'pdf'], 'png' => ['photo.png', 'png'], 'jpg' => ['photo.jpg', 'jpg'], 'jpeg extension' => ['photo.JPEG', 'jpg']];
    }

    #[DataProvider('acceptedFiles')]
    public function test_accepted_files_are_stored_privately_as_pending_and_queued_for_scanning(string $name, string $type): void
    {
        $user = $this->youth();
        $content = match ($type) {
            'pdf' => $this->pdfBytes(),
            'png' => $this->pngBytes(),
            default => $this->jpgBytes(),
        };

        $response = $this->actingAs($user)->postJson(self::URL, ['file' => $this->file($name, $content)])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.type', $type)
            ->assertJsonMissingPath('data.storage_key')
            ->assertJsonMissingPath('data.sha256');

        $document = Document::findOrFail($response->json('data.id'));
        $this->assertSame("users/{$user->id}/documents/{$document->id}", $document->storage_key);
        $this->assertSame($content, $this->disk()->get($document->storage_key));
        $this->assertSame(hash('sha256', $content), $document->sha256);
        $this->assertSame(0, $document->scan_attempts);
        Queue::assertPushedOn('scans', ScanDocument::class, fn (ScanDocument $job) => $job->documentId === $document->id);
    }

    /** @return array<string, array{string, string}> */
    public static function refusedFiles(): array
    {
        $exe = "MZ\x90\x00".str_repeat("\x00", 60).'This program cannot be run in DOS mode.';

        return [
            'renamed executable' => ['setup.pdf', $exe],
            'doc' => ['letter.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 100)],
            'docm' => ['letter.docm', "PK\x03\x04".str_repeat("\x00", 100)],
            'docx (Stage 7 only)' => ['letter.docx', "PK\x03\x04".str_repeat("\x00", 100)],
            'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'html named pdf' => ['page.pdf', '<!doctype html><html><script>alert(1)</script></html>'],
            'png named pdf' => ['photo.pdf', ''],
            'pdf signature not at byte 0' => ['late.pdf', "   \n%PDF-1.4\n%%EOF\n"],
            'no extension' => ['README', '%PDF-1.4'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_other_files_are_refused_and_nothing_is_stored(string $name, string $content): void
    {
        if ($content === '') {
            $content = $this->pngBytes();
        }
        $user = $this->youth();

        $this->actingAs($user)->postJson(self::URL, ['file' => $this->file($name, $content)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertSame(0, Document::count());
        $this->assertSame([], $this->disk()->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_empty_and_oversized_files_are_refused(): void
    {
        $user = $this->youth();

        $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('empty.pdf', '')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $oversized = $this->pdfBytes().str_repeat('x', 5 * 1024 * 1024);
        $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('big.pdf', $oversized)])
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'The file must be 5 MB or smaller.');

        $this->assertSame(0, Document::count());
    }

    public function test_the_quota_is_reserved_before_storage_and_counts_pending_clean_and_failed(): void
    {
        $user = $this->youth();
        $quota = (int) config('documents.quota_bytes');
        // Counted: pending, clean, failed. Not counted: infected and deleted.
        $this->document($user, ['size_bytes' => 4 * 1024 * 1024]);
        foreach (range(1, 11) as $i) {
            $this->document($user, ['size_bytes' => 4 * 1024 * 1024, 'scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        }
        $this->document($user, ['size_bytes' => 5 * 1024 * 1024, 'scan_status' => Document::INFECTED, 'scanned_at' => now(), 'storage_key' => null]);
        $this->document($user, ['size_bytes' => 5 * 1024 * 1024, 'deleted_at' => now(), 'storage_key' => null]);
        $used = 12 * 4 * 1024 * 1024;
        $files = count($this->disk()->allFiles());

        $content = $this->pdfBytes().str_repeat('y', $quota - $used - strlen($this->pdfBytes()) + 1);
        $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('over.pdf', $content)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertCount($files, $this->disk()->allFiles(), 'Nothing over quota reaches storage.');

        $exact = substr($content, 0, -1);
        $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('exact.pdf', $exact)])->assertCreated();
        $this->actingAs($user)->getJson(self::URL)
            ->assertJsonPath('meta.used_bytes', $quota)
            ->assertJsonPath('meta.limit_bytes', $quota);
    }

    public function test_a_storage_failure_removes_the_reservation_and_queues_nothing(): void
    {
        $user = $this->youth();
        Storage::shouldReceive('disk->writeStream')->andThrow(new \RuntimeException('minio down'));

        $response = $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('report.pdf', $this->pdfBytes())])
            ->assertStatus(503)->assertJsonPath('message', 'The document could not be stored. Please try again.');
        $this->assertStringNotContainsString('minio down', $response->getContent());

        $this->assertSame(0, Document::count());
        Queue::assertNothingPushed();
        $this->assertSame(0, AuditLog::where('action', 'document.uploaded')->count());
    }

    public function test_a_scan_that_cannot_be_queued_after_storage_does_not_fail_the_upload(): void
    {
        Exceptions::fake();
        $user = $this->youth();
        $bus = app(Dispatcher::class);
        $this->mock(Dispatcher::class, fn (MockInterface $mock) => $mock->shouldReceive('dispatch')
            ->andReturnUsing(fn ($job) => $job instanceof ScanDocument ? throw new \RuntimeException('redis down') : $bus->dispatch($job)));

        $id = $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('report.pdf', $this->pdfBytes())])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $document = Document::findOrFail($id);
        $this->assertSame(Document::PENDING, $document->scan_status);
        $this->assertTrue($this->disk()->exists($document->storage_key));
        $this->assertSame(1, AuditLog::where('action', 'document.uploaded')->count());
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'redis down');
    }

    public function test_an_audit_failure_after_storage_does_not_fail_the_upload(): void
    {
        Exceptions::fake();
        $user = $this->youth();
        $this->mock(AuditLogger::class, fn (MockInterface $mock) => $mock->shouldReceive('record')
            ->andReturnUsing(fn (string $action) => $action === 'document.uploaded' ? throw new \RuntimeException('audit down') : new AuditLog));

        $id = $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('report.pdf', $this->pdfBytes())])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $document = Document::findOrFail($id);
        $this->assertSame(Document::PENDING, $document->scan_status);
        $this->assertTrue($this->disk()->exists($document->storage_key));
        Queue::assertPushedOn('scans', ScanDocument::class, fn (ScanDocument $job) => $job->documentId === $id);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'audit down');
    }

    public function test_file_names_are_cleaned_and_never_reach_the_audit_log(): void
    {
        $user = $this->youth();
        $name = "..\\..\\etc/my\u{202E}fdp.exe\u{0007}  report.pdf";

        $id = $this->actingAs($user)->postJson(self::URL, ['file' => $this->file($name, $this->pdfBytes())])
            ->assertCreated()->json('data.id');

        $this->assertSame('myfdp.exe report.pdf', Document::findOrFail($id)->original_name);
        $log = AuditLog::where('action', 'document.uploaded')->sole();
        $this->assertEquals(['document_id' => $id, 'size_bytes' => strlen($this->pdfBytes()), 'mime_type' => 'application/pdf'], $log->metadata);
        $this->assertStringNotContainsString('report', json_encode($log->toArray()));
        $this->assertStringNotContainsString(hash('sha256', $this->pdfBytes()), json_encode($log->toArray()));
    }

    public function test_uploads_are_rate_limited(): void
    {
        $user = $this->youth();
        for ($i = 0; $i < (int) config('documents.uploads_per_minute'); $i++) {
            $this->actingAs($user)->postJson(self::URL, ['file' => $this->file("r{$i}.pdf", $this->pdfBytes())])->assertCreated();
        }
        $this->actingAs($user)->postJson(self::URL, ['file' => $this->file('one-more.pdf', $this->pdfBytes())])->assertTooManyRequests();
    }

    public function test_only_signed_in_verified_talent_users_can_upload(): void
    {
        $this->postJson(self::URL, ['file' => $this->file('a.pdf', $this->pdfBytes())])->assertUnauthorized();
        $this->actingAs($this->user('client'))->postJson(self::URL, ['file' => $this->file('a.pdf', $this->pdfBytes())])->assertForbidden();
        $this->assertSame(0, Document::count());
    }

    public function test_an_unverified_youth_cannot_list_or_upload_documents(): void
    {
        $this->actingAs(User::factory()->unverified()->withRoles('youth')->create());

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, ['file' => $this->file('a.pdf', $this->pdfBytes())])->assertForbidden();

        $this->assertSame(0, Document::count());
        $this->assertSame([], $this->disk()->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_a_suspended_youth_cannot_list_or_upload_documents(): void
    {
        $this->actingAs(User::factory()->suspended()->withRoles('youth')->create());

        $this->getJson(self::URL)->assertForbidden()->assertJsonPath('code', 'account_suspended');
        $this->postJson(self::URL, ['file' => $this->file('a.pdf', $this->pdfBytes())])
            ->assertForbidden()->assertJsonPath('code', 'account_suspended');

        $this->assertSame(0, Document::count());
        $this->assertSame([], $this->disk()->allFiles());
        Queue::assertNothingPushed();
    }
}
