<?php

namespace App\Modules\Talent\Moderation\Services;

use RuntimeException;

/**
 * HMAC-SHA-256 of an entry's EXACT wording (not normalised) for per-entry
 * moderation exceptions (D-077). Keys come from config('moderation'), never
 * APP_KEY. Each exception stores the key version it was made with, so it keeps
 * matching across deployments and rotation.
 *
 * verify() fails closed: an unknown or unavailable version, or any mismatch,
 * returns false.
 */
class ExceptionHasher
{
    /** @var array<string, string>|null version => raw key bytes */
    private ?array $keys = null;

    /** @return array<string, string> */
    public function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }
        $keys = [];
        foreach (array_filter(array_map('trim', explode(',', (string) config('moderation.hmac_keys')))) as $pair) {
            [$version, $encoded] = array_pad(explode(':', $pair, 2), 2, '');
            $raw = base64_decode($encoded, true);
            if (preg_match('/^v[0-9]{1,6}$/', $version) && $raw !== false && strlen($raw) >= 32) {
                $keys[$version] = $raw;
            }
        }

        return $this->keys = $keys;
    }

    /** @return list<string> */
    public function availableVersions(): array
    {
        return array_keys($this->keys());
    }

    public function currentVersion(): string
    {
        $current = (string) config('moderation.hmac_current');
        if (! array_key_exists($current, $this->keys())) {
            throw new RuntimeException('Moderation HMAC key is not configured (MODERATION_HMAC_KEYS / MODERATION_HMAC_CURRENT).');
        }

        return $current;
    }

    /** @return array{hmac: string, version: string} for a NEW exception */
    public function hashCurrent(string $wording): array
    {
        $version = $this->currentVersion();

        return ['hmac' => $this->hash($wording, $version), 'version' => $version];
    }

    public function hash(string $wording, string $version): string
    {
        $key = $this->keys()[$version] ?? throw new RuntimeException("Moderation HMAC key version [{$version}] is not available.");

        return hash_hmac('sha256', $wording, $key);
    }

    /** Fail closed: false for a missing version or any mismatch. */
    public function verify(?string $wording, string $hmac, string $version): bool
    {
        if ($wording === null || ! array_key_exists($version, $this->keys())) {
            return false;
        }

        return hash_equals($hmac, $this->hash($wording, $version));
    }

    public function isAvailable(string $version): bool
    {
        return array_key_exists($version, $this->keys());
    }
}
