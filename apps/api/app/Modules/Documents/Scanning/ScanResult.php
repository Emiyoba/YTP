<?php

namespace App\Modules\Documents\Scanning;

/**
 * A definitive scanner verdict. There is deliberately no "unknown" or "error"
 * result: anything that is not a definitive verdict is a ScannerUnavailable
 * exception, so it can never be mistaken for a clean result (D-038).
 */
final readonly class ScanResult
{
    public const CLEAN = 'clean';

    public const INFECTED = 'infected';

    private function __construct(
        public string $status,
        public ?string $threat,
    ) {}

    public static function clean(): self
    {
        return new self(self::CLEAN, null);
    }

    public static function infected(string $threat): self
    {
        return new self(self::INFECTED, $threat);
    }

    public function isClean(): bool
    {
        return $this->status === self::CLEAN;
    }
}
