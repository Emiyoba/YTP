<?php

namespace App\Services\Health;

use App\Modules\Documents\Scanning\MalwareScanner;
use Closure;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs dependency checks for GET /api/v1/health.
 *
 * Each check is a closure that throws on failure. Failure details are logged,
 * never returned to the client (the endpoint is public).
 */
class HealthChecker
{
    /** @var array<string, Closure(): void> */
    private array $checks;

    /** @var array<string, Closure(): void> */
    private array $informational;

    /**
     * @param  array<string, Closure(): void>|null  $checks  Override the default checks (tests).
     * @param  array<string, Closure(): void>|null  $informational  Override the reported-only checks (tests).
     */
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly RedisManager $redis,
        private readonly FilesystemFactory $storage,
        ?array $checks = null,
        ?array $informational = null,
    ) {
        $this->checks = $checks ?? $this->defaultChecks();
        $this->informational = $informational ?? $this->defaultInformational();
    }

    /**
     * `checks` decide liveness (503 when any fails). `informational` checks are
     * reported but never change the status: the malware scanner may be
     * unavailable while the API keeps serving, because uploads fail closed
     * (D-038, D-088 item 10).
     *
     * @return array{status: 'ok'|'degraded', checks: array<string, array{status: 'ok'|'fail', latency_ms: float}>, informational: array<string, array{status: 'ok'|'unavailable', latency_ms: float}>}
     */
    public function run(): array
    {
        $results = $this->runAll($this->checks, 'fail');
        $healthy = collect($results)->every(fn (array $r) => $r['status'] === 'ok');

        return [
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $results,
            'informational' => $this->runAll($this->informational, 'unavailable'),
        ];
    }

    /**
     * @param  array<string, Closure(): void>  $checks
     * @return array<string, array{status: string, latency_ms: float}>
     */
    private function runAll(array $checks, string $failure): array
    {
        $results = [];

        foreach ($checks as $name => $check) {
            $started = hrtime(true);

            try {
                $check();
                $status = 'ok';
            } catch (Throwable $e) {
                $status = $failure;
                Log::warning('Health check failed', [
                    'check' => $name,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
            }

            $results[$name] = [
                'status' => $status,
                'latency_ms' => round((hrtime(true) - $started) / 1e6, 1),
            ];
        }

        return $results;
    }

    /** @return array<string, Closure(): void> */
    private function defaultInformational(): array
    {
        return [
            'scanner' => function (): void {
                app(MalwareScanner::class)->ping();
            },
        ];
    }

    /** @return array<string, Closure(): void> */
    private function defaultChecks(): array
    {
        return [
            'database' => function (): void {
                $this->db->connection()->select('select 1');
            },
            'redis' => function (): void {
                $pong = $this->redis->connection()->ping();
                if ($pong === false) {
                    throw new \RuntimeException('Redis did not answer PING.');
                }
            },
            'storage' => function (): void {
                // HEAD on the private bucket: proves reachability and credentials
                // without writing anything.
                /** @var AwsS3V3Adapter $disk */
                $disk = $this->storage->disk('s3-private');
                $disk->getClient()->headBucket(['Bucket' => $disk->getConfig()['bucket']]);
            },
        ];
    }
}
