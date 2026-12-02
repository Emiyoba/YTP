<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/**
 * Listing, downloading, retrying and deleting (D-038, D-039, D-040, D-088):
 * owner-only; nothing usable unless clean; downloads through a 5-minute signed
 * link bound to the owner's session, streamed as an attachment.
 */
class DocumentAccessTest extends DocumentsTestCase
{
    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => 'application/json'];

    private function clean(User $owner, string $content = ''): Document
    {
        return $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'original_name' => 'Ndola diploma ü.pdf'],
            $content !== '' ? $content : $this->pdfBytes());
    }

    public function test_the_list_shows_only_the_owners_documents_and_recently_removed_infected_files(): void
    {
        $owner = $this->youth();
        $mine = $this->clean($owner);
        $pending = $this->document($owner);
        $deleted = $this->document($owner, ['deleted_at' => now(), 'storage_key' => null]);
        $infected = $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now()->subDays(29), 'storage_key' => null]);
        $old = $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now()->subDays(31), 'storage_key' => null]);
        $this->clean($this->youth());

        $ids = collect($this->actingAs($owner)->getJson('/api/v1/me/documents')->assertOk()
            ->assertJsonPath('meta.scanner_available', true)->json('data'))->pluck('id')->sort()->values()->all();

        $expected = collect([$mine->id, $pending->id, $infected->id])->sort()->values()->all();
        $this->assertSame($expected, $ids);
        $this->assertNotContains($deleted->id, $ids);
        $this->assertNotContains($old->id, $ids);
    }

    public function test_an_unavailable_scanner_is_reported_in_the_list(): void
    {
        $this->useScanner(new ScannerUnavailable('down'));

        $this->actingAs($this->youth())->getJson('/api/v1/me/documents')->assertOk()->assertJsonPath('meta.scanner_available', false);
    }

    public function test_a_clean_document_downloads_through_a_signed_session_bound_attachment(): void
    {
        $owner = $this->youth();
        $content = $this->pdfBytes('Grade 12 certificate');
        $document = $this->clean($owner, $content);

        $link = $this->actingAs($owner)->postJson("/api/v1/me/documents/{$document->id}/download")->assertOk()->json('data');
        $this->assertStringContainsString('signature=', $link['url']);
        $this->assertEqualsWithDelta(now()->addMinutes(5)->getTimestamp(), strtotime($link['expires_at']), 5);

        $response = $this->actingAs($owner)->get($link['url'], self::SPA)->assertOk();
        $this->assertSame($content, $response->streamedContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString("filename*=utf-8''Ndola%20diploma%20%C3%BC.pdf", (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame("sandbox; default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertSame(['document_id' => $document->id], AuditLog::where('action', 'document.download_issued')->sole()->metadata);
        $this->assertStringNotContainsString('signature', json_encode(AuditLog::all()->toArray()), 'Links are never logged.');
    }

    public function test_a_link_alone_is_not_enough_and_cannot_be_reused_by_anyone_else(): void
    {
        $owner = $this->youth();
        $document = $this->clean($owner);
        $url = $this->actingAs($owner)->postJson("/api/v1/me/documents/{$document->id}/download")->json('data.url');

        $this->app['auth']->forgetGuards();
        $this->get($url, self::SPA)->assertUnauthorized();
        $this->actingAsFresh($this->youth())->get($url, self::SPA)->assertNotFound();
        $this->actingAsFresh($owner)->get($url.'x', self::SPA)->assertForbidden();
        $this->actingAsFresh($owner)->get(str_replace($document->id, (string) $this->clean($owner)->id, $url), self::SPA)->assertForbidden();

        $this->travel(6)->minutes();
        $this->actingAsFresh($owner)->get($url, self::SPA)->assertForbidden();
    }

    public function test_a_link_stops_working_once_the_document_is_deleted(): void
    {
        $owner = $this->youth();
        $document = $this->clean($owner);
        $url = $this->actingAs($owner)->postJson("/api/v1/me/documents/{$document->id}/download")->json('data.url');

        $this->actingAs($owner)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNoContent();

        $this->actingAs($owner)->get($url, self::SPA)->assertNotFound();
    }

    public function test_nothing_is_downloadable_unless_clean(): void
    {
        $owner = $this->youth();
        $pending = $this->document($owner);
        $failed = $this->document($owner, ['scan_status' => Document::FAILED]);
        $infected = $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now(), 'storage_key' => null]);

        $this->actingAs($owner)->postJson("/api/v1/me/documents/{$pending->id}/download")->assertStatus(409);
        $this->actingAs($owner)->postJson("/api/v1/me/documents/{$failed->id}/download")->assertStatus(409);
        $this->actingAs($owner)->postJson("/api/v1/me/documents/{$infected->id}/download")->assertNotFound();
        $this->assertSame(0, AuditLog::where('action', 'document.download_issued')->count());
    }

    public function test_other_users_documents_are_404_everywhere(): void
    {
        $document = $this->clean($this->youth());
        $other = $this->youth();

        $this->actingAs($other)->postJson("/api/v1/me/documents/{$document->id}/download")->assertNotFound();
        $this->actingAs($other)->postJson("/api/v1/me/documents/{$document->id}/retry")->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNotFound();
        $this->actingAs($other)->postJson('/api/v1/me/documents/not-a-uuid/download')->assertNotFound();
        $this->assertNull($document->fresh()->deleted_at);
    }

    public function test_deleting_keeps_a_tombstone_and_removes_the_stored_file(): void
    {
        $owner = $this->youth();
        $document = $this->clean($owner);
        $key = $document->storage_key;

        $this->actingAs($owner)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNoContent();

        $tombstone = Document::findOrFail($document->id);
        $this->assertNotNull($tombstone->deleted_at);
        $this->assertNull($tombstone->storage_key);
        $this->assertFalse($this->disk()->exists($key));
        $this->assertSame(['document_id' => $document->id], AuditLog::where('action', 'document.deleted')->sole()->metadata);
        $this->actingAs($owner)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNotFound();
    }

    public function test_a_failed_document_can_be_checked_again_three_times_a_day(): void
    {
        Queue::fake();
        $owner = $this->youth();
        $document = $this->document($owner, ['scan_status' => Document::FAILED, 'scan_attempts' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($owner)->postJson("/api/v1/me/documents/{$document->id}/retry")->assertStatus(202)->assertJsonPath('data.status', 'pending');
            $this->assertSame(0, $document->fresh()->scan_attempts);
            // The faked queue never runs the scan, so release its one-per-document lock as a finished
            // scan would, and let the check fail again.
            Cache::lock('laravel_unique_job:'.ScanDocument::class.':'.$document->id)->forceRelease();
            Document::whereKey($document->id)->update(['scan_status' => Document::FAILED]);
        }
        $this->actingAs($owner)->postJson("/api/v1/me/documents/{$document->id}/retry")->assertTooManyRequests();

        Queue::assertPushed(ScanDocument::class, 3);
    }

    public function test_only_a_failed_document_can_be_checked_again(): void
    {
        Queue::fake();
        $owner = $this->youth();

        foreach ([$this->document($owner), $this->clean($owner)] as $document) {
            $this->actingAs($owner)->postJson("/api/v1/me/documents/{$document->id}/retry")->assertStatus(409);
        }
        Queue::assertNothingPushed();
    }
}
