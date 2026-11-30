<?php

namespace Tests\Integration;

use App\Modules\Documents\Scanning\ClamAvScanner;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use Tests\TestCase;

/**
 * The real clamd service (docker compose `clamav`, M2 Stage 6, D-042, D-088).
 *
 * The EICAR test string is assembled at run time from two halves, so no file
 * on disk contains it and the host's antivirus has nothing to quarantine.
 */
class ClamAvScannerTest extends TestCase
{
    private function scanner(): ClamAvScanner
    {
        return app(ClamAvScanner::class);
    }

    /** @return resource */
    private function content(string $bytes)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);

        return $stream;
    }

    private static function eicar(): string
    {
        return 'X5O!P%@AP[4\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
    }

    public function test_the_scanner_answers_and_reports_the_pinned_engine(): void
    {
        $this->scanner()->ping();

        $this->assertStringStartsWith('ClamAV 1.5.5/', $this->scanner()->version());
    }

    public function test_the_eicar_test_file_is_infected(): void
    {
        $result = $this->scanner()->scan($this->content(self::eicar()));

        $this->assertFalse($result->isClean());
        $this->assertStringContainsStringIgnoringCase('eicar', (string) $result->threat);
    }

    public function test_a_clean_pdf_is_clean(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
            ."2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n"
            ."trailer<</Root 1 0 R>>\n%%EOF\n";

        $this->assertTrue($this->scanner()->scan($this->content($pdf))->isClean());
    }

    public function test_a_stream_over_the_scanner_limit_is_refused_by_clamd_not_passed(): void
    {
        // Lift the client-side guard so clamd's own StreamMaxLength (6 MB) is exercised.
        $config = config('documents.scanner');
        $scanner = ClamAvScanner::fromConfig(['max_stream_bytes' => 20 * 1024 * 1024] + $config);

        $this->expectException(ScannerUnavailable::class);
        $scanner->scan($this->content(str_repeat("\0", 7 * 1024 * 1024)));
    }

    public function test_an_unreachable_scanner_is_never_clean(): void
    {
        $config = config('documents.scanner');
        $scanner = ClamAvScanner::fromConfig(['port' => 1, 'connect_timeout' => 1.0] + $config);

        $this->expectException(ScannerUnavailable::class);
        $scanner->scan($this->content('hello'));
    }
}
