<?php

namespace Tests\Feature\Documents;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use App\Modules\Documents\Scanning\ScanResult;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Documents\Support\StoredFileUnreadable;
use App\Modules\Identity\Services\AccountDeletionService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToReadFile;
use Mockery;

/**
 * The scan lifecycle (D-038, D-088 items 3 and 4): only a definitive clean
 * verdict makes a document clean; detections remove the file at once; scanner
 * failures are retried and finally fail; concurrent changes win over the scan.
 */
class ScanDocumentTest extends DocumentsTestCase
{
    private function scan(Document $document): void
    {
        app()->call([new ScanDocument($document->id), 'handle']);
    }

    public function test_a_clean_verdict_makes_the_document_clean(): void
    {
        $document = $this->document($this->youth());

        $this->scan($document);

        $document->refresh();
        $this->assertSame(Document::CLEAN, $document->scan_status);
        $this->assertNotNull($document->scanned_at);
        $this->assertSame('ClamAV 1.5.5/28197/test', $document->scanner_version);
        $this->assertSame(1, $document->scan_attempts);
        $this->assertTrue($this->disk()->exists($document->storage_key));
        $this->assertSame(['document_id' => $document->id], AuditLog::where('action', 'document.scan_clean')->sole()->metadata);
    }

    public function test_a_detection_makes_the_document_infected_and_removes_the_file_at_once(): void
    {
        $this->useScanner(ScanResult::infected('Win.Test.EICAR_HDB-1'));
        $document = $this->document($this->youth());
        $key = $document->storage_key;

        $this->scan($document);

        $document->refresh();
        $this->assertSame(Document::INFECTED, $document->scan_status);
        $this->assertNull($document->storage_key);
        $this->assertSame('Win.Test.EICAR_HDB-1', $document->threat_name);
        $this->assertFalse($this->disk()->exists($key));
        $log = AuditLog::where('action', 'document.infected')->sole();
        $this->assertStringNotContainsString('EICAR', json_encode($log->toArray()), 'The threat name is not in the audit entry.');
    }

    public function test_a_scanner_failure_is_retried_and_never_clean(): void
    {
        $this->useScanner(new ScannerUnavailable('The scanner is unreachable.'));
        $document = $this->document($this->youth());

        try {
            $this->scan($document);
            $this->fail('Expected the job to fail so the queue retries it.');
        } catch (ScannerUnavailable) {
        }

        $document->refresh();
        $this->assertSame(Document::PENDING, $document->scan_status);
        $this->assertSame(1, $document->scan_attempts);
        $this->assertTrue($this->disk()->exists($document->storage_key));
    }

    public function test_after_the_last_attempt_the_document_is_failed_never_clean(): void
    {
        $document = $this->document($this->youth());

        (new ScanDocument($document->id))->failed(new ScannerUnavailable('timed out'));

        $this->assertSame(Document::FAILED, $document->fresh()->scan_status);
        $this->assertEquals(['document_id' => $document->id, 'reason' => 'ScannerUnavailable'],
            AuditLog::where('action', 'document.scan_failed')->sole()->metadata);

        $clean = $this->document($this->youth(), ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        (new ScanDocument($clean->id))->failed(null);
        $this->assertSame(Document::CLEAN, $clean->fresh()->scan_status, 'A late failure never overrides a verdict.');
    }

    public function test_a_document_deleted_during_the_scan_keeps_its_tombstone(): void
    {
        $owner = $this->youth();
        $document = $this->document($owner);
        $this->scanner->during = fn () => app(DocumentService::class)->delete($owner, $document);

        $this->scan($document);

        $document->refresh();
        $this->assertNotNull($document->deleted_at);
        $this->assertSame(Document::PENDING, $document->scan_status, 'The clean verdict was discarded.');
        $this->assertNull($document->storage_key);
        $this->assertSame([], $this->disk()->allFiles());
        $this->assertSame(0, AuditLog::where('action', 'document.scan_clean')->count());
    }

    public function test_an_account_deleted_during_the_scan_wins_over_an_infected_verdict(): void
    {
        $this->useScanner(ScanResult::infected('Win.Test.EICAR_HDB-1'));
        $owner = $this->youth();
        $document = $this->document($owner);
        $this->scanner->during = fn () => app(AccountDeletionService::class)->delete($owner);

        $this->scan($document);

        $document->refresh();
        $this->assertNull($document->user_id);
        $this->assertNotNull($document->deleted_at);
        $this->assertNull($document->threat_name, 'The verdict was discarded: the document had already changed.');
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_an_unreadable_stored_file_is_never_scanned_or_made_clean_and_never_leaks_its_key(): void
    {
        $owner = $this->youth();
        $document = $this->document($owner);
        $key = $document->storage_key;
        // The row points at a file the storage cannot return (lost or unreadable object). The
        // documents disk is configured to throw, so the storage error names the key.
        $this->disk()->delete($key);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = $event;
        });
        // Every exception the worker sees: the retried attempts and the final failure.
        $thrown = [];
        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event) use (&$thrown) {
            $thrown[] = $event->exception;
        });
        Event::listen(JobFailed::class, function (JobFailed $event) use (&$thrown) {
            $thrown[] = $event->exception;
        });

        // The real worker on the database queue, through all three attempts and their back-offs.
        ScanDocument::dispatch($document->id)->onConnection('database');
        $output = '';
        foreach ([[1, 31], [2, 121], [3, 0]] as [$attempt, $wait]) {
            Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'scans', '--once' => true, '--sleep' => 0]);
            $output .= Artisan::output();
            $this->assertSame($attempt, $document->fresh()->scan_attempts);
            $this->assertNotSame(Document::CLEAN, $document->fresh()->scan_status);
            $this->travel($wait)->seconds();
        }

        // Never scanned, never clean; after the last attempt the document is failed and the job recorded.
        $this->assertSame(0, $this->scanner->scans, 'Nothing was sent to the scanner.');
        $this->assertSame(Document::FAILED, $document->fresh()->scan_status);
        $this->assertSame(0, DB::table('jobs')->count(), 'No attempt is left queued.');
        $failedJob = DB::table('failed_jobs')->sole();
        $this->assertStringStartsWith(StoredFileUnreadable::class.': The stored document file could not be read.', $failedJob->exception);

        // The storage error is replaced, never chained: every exception the worker saw is the safe one
        // with nothing behind it, and the recorded exception has no "Next" section for a previous one.
        $this->assertNotEmpty($thrown);
        foreach ($thrown as $exception) {
            $this->assertInstanceOf(StoredFileUnreadable::class, $exception);
            $this->assertNull($exception->getPrevious());
        }
        $this->assertStringNotContainsString(UnableToReadFile::class, $failedJob->exception);
        $this->assertStringNotContainsString('Unable to read file', $failedJob->exception);
        $this->assertStringNotContainsString("\nNext ", $failedJob->exception);

        // Audit metadata: id and exception class only.
        $this->assertEquals(['document_id' => $document->id, 'reason' => 'StoredFileUnreadable'],
            AuditLog::where('action', 'document.scan_failed')->sole()->metadata);
        $this->assertSame(0, AuditLog::where('action', 'document.scan_clean')->count());

        // No storage key, owner id or storage error text in the failed-job record, the logs, the
        // worker's output or this document's audit entries. The owner's id is checked as the full
        // UUID and as the key's path segment, so a short or incidental substring cannot match.
        $this->assertTrue(Str::isUuid($owner->id));
        $documentAudit = json_encode(AuditLog::where('subject_id', $document->id)->get()->toArray());
        $logText = collect($logged)->map(function (MessageLogged $event) {
            $text = $event->message.' '.json_encode(array_diff_key($event->context, ['exception' => true]));
            for ($e = $event->context['exception'] ?? null; $e instanceof \Throwable; $e = $e->getPrevious()) {
                $text .= ' '.$e::class.' '.$e->getMessage();
            }

            return $text;
        })->implode("\n");
        $this->assertStringContainsString('The stored document file could not be read.', $logText, 'The failures were logged.');
        $sensitive = [$key, "users/{$owner->id}/", $owner->id, 'Unable to read file'];
        foreach (['failed job' => $failedJob->exception, 'logs' => $logText, 'worker output' => $output,
            'audit' => $documentAudit] as $where => $text) {
            foreach ($sensitive as $value) {
                $this->assertStringNotContainsString($value, $text, "Found in the {$where}.");
            }
        }
    }

    public function test_an_infected_file_whose_removal_throws_stays_infected_and_is_purged_later(): void
    {
        $this->assertInfectedFileIsLeftForTheSweep(
            fn ($delete) => $delete->andThrow(new \RuntimeException('storage unavailable for users/secret-key')),
            \RuntimeException::class,
        );
    }

    public function test_an_infected_file_whose_removal_is_refused_stays_infected_and_is_purged_later(): void
    {
        $this->assertInfectedFileIsLeftForTheSweep(fn ($delete) => $delete->andReturn(false), 'refused');
    }

    /**
     * Runs an infected scan while the storage fails to delete the file in the given way, then checks
     * the verdict stands, the failure is logged safely, and the orphan sweep removes the leftover file.
     */
    private function assertInfectedFileIsLeftForTheSweep(callable $failDelete, string $reason): void
    {
        $this->useScanner(ScanResult::infected('Win.Test.EICAR_HDB-1'));
        $document = $this->document($this->youth());
        $key = $document->storage_key;
        $fake = $this->disk();
        // Only the deletion fails; reading the file for the scan behaves normally.
        $failing = Mockery::mock($fake);
        $failDelete($failing->shouldReceive('delete')->with($key)->once());
        Storage::set(config('documents.disk'), $failing);
        Log::spy();

        $this->scan($document);

        $document->refresh();
        $this->assertSame(Document::INFECTED, $document->scan_status, 'The verdict stands.');
        $this->assertNull($document->storage_key);
        $this->assertSame('Win.Test.EICAR_HDB-1', $document->threat_name);
        $this->assertTrue($fake->exists($key), 'The file is left behind for the sweep.');
        // Logged by document id and reason only: never the storage key or the exception message.
        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('warning', ['Stored document file could not be removed',
            ['document_id' => $document->id, 'reason' => $reason]])->once();

        // An hour later the orphan sweep removes it: no document refers to the key any more.
        Storage::set(config('documents.disk'), $fake);
        $this->travel(2)->hours();
        $this->artisan('ytp:documents-purge-orphans')->assertSuccessful();
        $this->assertFalse($fake->exists($key));
        $this->assertSame(Document::INFECTED, $document->fresh()->scan_status);
        $this->assertSame('Win.Test.EICAR_HDB-1', $document->fresh()->threat_name);
    }

    public function test_documents_that_are_not_pending_are_never_scanned(): void
    {
        $owner = $this->youth();
        $documents = [
            $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]),
            $this->document($owner, ['scan_status' => Document::FAILED]),
            $this->document($owner, ['deleted_at' => now(), 'storage_key' => null]),
        ];

        foreach ($documents as $document) {
            $this->scan($document);
        }
        app()->call([new ScanDocument('00000000-0000-0000-0000-000000000000'), 'handle']);

        $this->assertSame(0, $this->scanner->scans);
    }

    public function test_the_job_settings_match_the_queue_worker_and_carry_only_the_id(): void
    {
        $job = new ScanDocument('0190a3a2-0000-7000-8000-000000000000');

        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120], $job->backoff());
        $this->assertLessThan(90, $job->timeout, 'Below the queue retry_after of 90 seconds.');
        $this->assertSame('scans', $job->queue);
        $this->assertSame('0190a3a2-0000-7000-8000-000000000000', $job->uniqueId());
        $parameters = array_map(fn (\ReflectionParameter $p) => $p->getName(), (new \ReflectionClass($job))->getConstructor()->getParameters());
        $this->assertSame(['documentId'], $parameters, 'The payload is the document id only: no name, key or content.');
    }
}
