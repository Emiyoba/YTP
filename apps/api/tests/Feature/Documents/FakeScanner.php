<?php

namespace Tests\Feature\Documents;

use App\Modules\Documents\Scanning\MalwareScanner;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use App\Modules\Documents\Scanning\ScanResult;
use Closure;

/** A controllable scanner for document lifecycle tests (no network). */
final class FakeScanner implements MalwareScanner
{
    public int $scans = 0;

    /** @var (Closure(): void)|null runs during scan(), to simulate concurrent changes */
    public ?Closure $during = null;

    public function __construct(public ScanResult|ScannerUnavailable $outcome) {}

    public function ping(): void
    {
        if ($this->outcome instanceof ScannerUnavailable) {
            throw $this->outcome;
        }
    }

    public function version(): string
    {
        return 'ClamAV 1.5.5/28197/test';
    }

    public function scan($stream): ScanResult
    {
        $this->scans++;
        stream_get_contents($stream);
        if ($this->during !== null) {
            ($this->during)();
        }
        if ($this->outcome instanceof ScannerUnavailable) {
            throw $this->outcome;
        }

        return $this->outcome;
    }
}
