<?php

namespace Tests\Feature\Cvs;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use App\Modules\Documents\Scanning\ScanResult;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Models\TalentProject;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * Uploaded CVs (M2 Stage 7, M2_PLAN §4 and §1f, D-041, D-090, D-094): PDF or DOCX through the Stage 6
 * scanning lifecycle; only a clean file becomes a version, in the same transaction as the verdict.
 */
class CvUploadTest extends DocumentsTestCase
{
    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function docxBytes(bool $macro = false): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cv').'.docx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>My CV</w:t></w:r></w:p></w:body></w:document>');
        if ($macro) {
            $zip->addFromString('word/vbaProject.bin', 'macro');
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private function scan(string $documentId): void
    {
        app()->call([new ScanDocument($documentId), 'handle']);
    }

    private function upload(User $user, string $name, string $content, string $title = 'My uploaded CV'): array
    {
        return $this->actingAs($user)->post('/api/v1/me/cvs/upload', ['title' => $title, 'file' => $this->file($name, $content)], self::SPA)
            ->assertCreated()->json('data');
    }

    public function test_a_clean_docx_or_pdf_becomes_the_first_version_only_after_its_check(): void
    {
        $user = $this->youth();
        foreach ([['cv.docx', $this->docxBytes(), 'docx'], ['cv.pdf', $this->pdfBytes(), 'pdf']] as [$name, $content, $type]) {
            $cv = $this->upload($user, $name, $content);
            $this->assertSame('uploaded', $cv['kind']);
            $this->assertSame([], $cv['versions'], 'No version before the check.');
            $this->assertSame(['name' => $name, 'type' => $type, 'status' => 'pending'], $cv['pending_upload']);
            $document = Document::where('purpose', 'cv')->where('original_name', $name)->sole();
            Queue::assertPushedOn('scans', ScanDocument::class, fn (ScanDocument $job) => $job->documentId === $document->id);

            $this->scan($document->id);

            $shown = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$cv['id']}")->assertOk()->json('data');
            $this->assertNull($shown['pending_upload']);
            $this->assertSame(1, $shown['versions'][0]['version_number']);
            $this->assertSame('uploaded', $shown['versions'][0]['source']);
            $version = CvVersion::where('cv_id', $cv['id'])->sole();
            $this->assertSame($document->id, $version->document_id);
            $this->assertSame(['name' => $name, 'type' => $type, 'size_bytes' => strlen($content)], $version->content['file']);

            $url = $this->actingAs($user)->postJson("/api/v1/me/cvs/{$cv['id']}/versions/1/download")->assertOk()->json('data.url');
            $response = $this->actingAs($user)->get($url, self::SPA)->assertOk();
            $this->assertSame($content, $response->streamedContent());
            $this->assertSame($document->mime_type, $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        }
    }

    public function test_infected_or_failed_files_never_become_versions(): void
    {
        $user = $this->youth();
        $this->useScanner(ScanResult::infected('Win.Test.EICAR_HDB-1'));
        $infected = $this->upload($user, 'bad.pdf', $this->pdfBytes());
        $this->scan(Document::where('original_name', 'bad.pdf')->value('id'));
        $this->actingAs($user)->getJson("/api/v1/me/cvs/{$infected['id']}")
            ->assertJsonPath('data.versions', [])->assertJsonPath('data.pending_upload.status', 'infected');

        $this->useScanner(new ScannerUnavailable('down'));
        $failed = $this->upload($user, 'later.pdf', $this->pdfBytes());
        $doc = Document::where('original_name', 'later.pdf')->value('id');
        (new ScanDocument($doc))->failed(new ScannerUnavailable('down'));
        $this->actingAs($user)->getJson("/api/v1/me/cvs/{$failed['id']}")
            ->assertJsonPath('data.versions', [])->assertJsonPath('data.pending_upload.status', 'failed');
        $this->assertSame(0, CvVersion::count());
    }

    public function test_macro_documents_and_other_files_are_refused(): void
    {
        $user = $this->youth();
        foreach ([
            ['macro.docx', $this->docxBytes(true)],
            ['letter.docm', $this->docxBytes(true)],
            ['old.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 100)],
            ['photo.png', $this->pngBytes()],
            ['setup.pdf', "MZ\x90\x00".str_repeat("\x00", 60)],
            ['zip.docx', "PK\x03\x04".str_repeat("\x00", 60)],
        ] as [$name, $content]) {
            $this->actingAs($user)->post('/api/v1/me/cvs/upload', ['title' => 'CV', 'file' => $this->file($name, $content)], self::SPA)
                ->assertUnprocessable()
                ->assertJsonPath('errors.file.0', "Choose a PDF or Word (DOCX) file without macros. The file's contents must match its type.");
        }
        $this->assertSame(0, Cv::count());
        $this->assertSame(0, Document::count());
    }

    public function test_cv_files_stay_out_of_documents_and_evidence(): void
    {
        $user = $this->youth();
        $this->upload($user, 'cv.pdf', $this->pdfBytes());
        $document = Document::where('purpose', 'cv')->sole();
        $this->scan($document->id);

        $this->actingAs($user)->getJson('/api/v1/me/documents')->assertJsonPath('data', [])->assertJsonPath('meta.used_bytes', $document->size_bytes);
        $this->actingAs($user)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNotFound();
        $this->actingAs($user)->postJson("/api/v1/me/documents/{$document->id}/download")->assertNotFound();

        $project = new TalentProject;
        $project->forceFill(['user_id' => $user->id, 'type' => 'academic', 'title' => 'Thesis', 'position' => 0])->save();
        $this->actingAs($user)->putJson("/api/v1/me/talent/projects/{$project->id}/evidence/{$document->id}")->assertNotFound();
        try {
            DB::transaction(fn () => DB::table('talent_evidence')->insert([
                'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'document_id' => $document->id, 'record_type' => 'project', 'record_id' => $project->id,
            ]));
            $this->fail('A CV file must not be attachable as evidence.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Only a clean document of the same user can be attached (D-038).', $e->getMessage());
        }
    }

    public function test_a_new_file_becomes_the_next_version_and_waits_for_the_previous_check(): void
    {
        $user = $this->youth();
        $cv = $this->upload($user, 'v1.pdf', $this->pdfBytes());
        $this->actingAs($user)->post("/api/v1/me/cvs/{$cv['id']}/upload", ['file' => $this->file('v2.pdf', $this->pdfBytes('second'))], self::SPA)
            ->assertStatus(409)->assertJsonPath('message', 'The previous file for this CV is still being checked. Try again when the check is complete.');

        $this->scan(Document::where('original_name', 'v1.pdf')->value('id'));
        $this->actingAs($user)->post("/api/v1/me/cvs/{$cv['id']}/upload", ['file' => $this->file('v2.docx', $this->docxBytes())], self::SPA)->assertStatus(202);
        $this->scan(Document::where('original_name', 'v2.docx')->value('id'));
        $this->assertSame([1, 2], CvVersion::where('cv_id', $cv['id'])->orderBy('version_number')->pluck('version_number')->all());

        $built = $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'Built', 'template' => 'classic'])->json('data.id');
        $this->actingAs($user)->post("/api/v1/me/cvs/{$built}/upload", ['file' => $this->file('x.pdf', $this->pdfBytes())], self::SPA)->assertStatus(409);
    }

    public function test_at_most_ten_uploaded_versions_in_total(): void
    {
        $user = $this->youth();
        $cv = $this->upload($user, 'f0.pdf', $this->pdfBytes('0'));
        $this->scan(Document::where('original_name', 'f0.pdf')->value('id'));
        for ($i = 1; $i < 10; $i++) {
            $this->resetRateLimits();
            $this->actingAs($user)->post("/api/v1/me/cvs/{$cv['id']}/upload", ['file' => $this->file("f{$i}.pdf", $this->pdfBytes((string) $i))], self::SPA)->assertStatus(202);
            $this->scan(Document::where('original_name', "f{$i}.pdf")->value('id'));
        }
        $this->resetRateLimits();
        $this->actingAs($user)->post("/api/v1/me/cvs/{$cv['id']}/upload", ['file' => $this->file('f10.pdf', $this->pdfBytes('10'))], self::SPA)
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'You can keep up to 10 uploaded CV files. Delete an older version first.');
        $this->assertSame(10, CvVersion::where('source', 'uploaded')->count());
    }

    public function test_deleting_an_uploaded_version_or_the_account_removes_the_file_and_keeps_a_tombstone(): void
    {
        $user = $this->youth();
        $cv = $this->upload($user, 'cv.pdf', $this->pdfBytes());
        $document = Document::where('purpose', 'cv')->sole();
        $this->scan($document->id);
        $key = $document->storage_key;

        $this->actingAs($user)->deleteJson("/api/v1/me/cvs/{$cv['id']}/versions/1")->assertOk();
        $this->assertNotNull($document->fresh()->deleted_at);
        $this->assertNull($document->fresh()->storage_key);
        $this->assertFalse($this->disk()->exists($key));

        $second = $this->upload($user, 'again.pdf', $this->pdfBytes('again'));
        $this->scan(Document::where('original_name', 'again.pdf')->value('id'));
        $againKey = Document::where('original_name', 'again.pdf')->value('storage_key');
        app(AccountDeletionService::class)->delete($user);
        $this->assertSame(0, Cv::count());
        $this->assertSame(0, CvVersion::count());
        $this->assertSame(0, Document::whereNotNull('user_id')->count());
        $this->assertFalse($this->disk()->exists($againKey));
        $this->assertSame(2, AuditLog::where('action', 'identity.account_deleted')->sole()->metadata['cvs_deleted']);
        $this->assertNotEmpty($second['id']);
    }

    public function test_a_storage_failure_leaves_no_empty_cv(): void
    {
        $user = $this->youth();
        Storage::shouldReceive('disk->writeStream')->andThrow(new \RuntimeException('minio down'));

        $this->actingAs($user)->post('/api/v1/me/cvs/upload', ['title' => 'CV', 'file' => $this->file('cv.pdf', $this->pdfBytes())], self::SPA)
            ->assertStatus(503)->assertJsonPath('message', 'The CV could not be stored. Please try again.');
        $this->assertSame(0, Cv::count());
        $this->assertSame(0, Document::count());
    }
}
