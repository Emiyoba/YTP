<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\MalwareScanner;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use App\Modules\Documents\Scanning\ScanResult;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Talent\TalentTestCase;

/**
 * Helpers for M2 Stage 6 document tests (D-088). Storage is faked; the scanner
 * is a FakeScanner unless a test binds another outcome.
 */
abstract class DocumentsTestCase extends TalentTestCase
{
    protected FakeScanner $scanner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('documents.disk'));
        $this->useScanner(ScanResult::clean());
    }

    protected function useScanner(ScanResult|ScannerUnavailable $outcome): FakeScanner
    {
        $this->scanner = new FakeScanner($outcome);
        $this->app->instance(MalwareScanner::class, $this->scanner);

        return $this->scanner;
    }

    protected function disk(): Filesystem
    {
        return Storage::disk(config('documents.disk'));
    }

    protected function pdfBytes(string $text = 'Certificate'): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n"
            ."% {$text}\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    protected function pngBytes(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    protected function jpgBytes(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    protected function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /**
     * A stored document created directly (bypassing the API), for lifecycle tests.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function document(User $owner, array $attributes = [], ?string $content = null): Document
    {
        $id = (string) Str::uuid7();
        $content ??= $this->pdfBytes();
        $key = array_key_exists('storage_key', $attributes) ? $attributes['storage_key'] : "users/{$owner->id}/documents/{$id}";
        if ($key !== null) {
            $this->disk()->put($key, $content);
        }

        $document = new Document;
        $document->forceFill($attributes + [
            'id' => $id,
            'user_id' => $owner->id,
            'purpose' => 'evidence',
            'original_name' => 'certificate.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'sha256' => hash('sha256', $content),
            'storage_key' => $key,
            'scan_status' => Document::PENDING,
        ])->save();

        return $document->fresh();
    }
}
