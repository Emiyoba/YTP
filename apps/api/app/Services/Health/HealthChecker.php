<?php

namespace App\Services\Health;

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

    /**
     * @param  array<string, Closure(): void>|null  $checks  Override the default checks (tests).
     */
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly RedisManager $redis,
        private readonly FilesystemFactory $storage,
        ?array $checks = null,
    ) {
        $this->checks = $checks ?? $this->defaultChecks();
    }

    /**
     * @return array{status: 'ok'|'degraded', checks: array<string, array{status: 'ok'|'fail', latency_ms: float}>}
     */
    public function run(): array
    {
        $results = [];

        foreach ($this->checks as $name => $check) {
            $started = hrtime(true);

            try {
                $check();
                $status = 'ok';
            } catch (Throwable $e) {
                $status = 'fail';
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

        $healthy = collect($results)->every(fn (array $r) => $r['status'] === 'ok');

        return ['status' => $healthy ? 'ok' : 'degraded', 'checks' => $results];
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
