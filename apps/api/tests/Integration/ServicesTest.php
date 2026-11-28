<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Talks to the real Docker services. Run inside the `api` container:
 *   docker compose exec api php artisan test
 */
class ServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_every_real_dependency_ok(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.redis.status', 'ok')
            ->assertJsonPath('checks.storage.status', 'ok');
    }

    public function test_health_endpoint_reports_an_unreachable_database(): void
    {
        config(['database.connections.pgsql.port' => 1]);
        DB::purge('pgsql');

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('checks.database.status', 'fail')
            ->assertJsonPath('checks.redis.status', 'ok');

        // Restore so RefreshDatabase can roll back its transaction.
        config(['database.connections.pgsql.port' => 5432]);
        DB::purge('pgsql');
    }

    public function test_postgresql_is_used_with_uuid_primary_keys(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('ytp_test', DB::connection()->getDatabaseName());

        $user = User::factory()->create();

        $this->assertTrue(Str::isUuid($user->id));
        $this->assertSame('uuid', DB::selectOne(
            "select data_type from information_schema.columns where table_name = 'users' and column_name = 'id'"
        )->data_type);
    }

    public function test_sanctum_tokens_attach_to_uuid_users(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('integration-test');

        $this->assertSame($user->id, $token->accessToken->tokenable_id);
    }

    public function test_redis_round_trip(): void
    {
        $key = 'integration:'.Str::uuid();
        Redis::setex($key, 10, 'ytp');

        $this->assertSame('ytp', Redis::get($key));
        Redis::del($key);
    }

    public function test_private_storage_round_trip_and_no_anonymous_access(): void
    {
        $disk = Storage::disk('s3-private');
        $path = 'integration/'.Str::uuid().'.txt';

        $disk->put($path, 'private content');
        $this->assertSame('private content', $disk->get($path));

        // Anonymous HTTP access to the private bucket is denied.
        $bucket = config('filesystems.disks.s3-private.bucket');
        $this->assertSame(403, Http::get("http://minio:9000/{$bucket}/{$path}")->status());

        $disk->delete($path);
        $this->assertFalse($disk->exists($path));
    }

    public function test_public_bucket_allows_anonymous_read(): void
    {
        $disk = Storage::disk('s3-public');
        $path = 'integration/'.Str::uuid().'.txt';
        $disk->put($path, 'public content');

        $bucket = config('filesystems.disks.s3-public.bucket');
        $this->assertSame('public content', Http::get("http://minio:9000/{$bucket}/{$path}")->body());

        $disk->delete($path);
    }

    public function test_mail_is_delivered_to_mailpit(): void
    {
        config(['mail.default' => 'smtp']);
        $subject = 'YTP integration '.Str::uuid();

        Mail::raw('Hello from the YTP integration test.', function ($message) use ($subject) {
            $message->to('test@ytp.local')->subject($subject);
        });

        $found = Http::get('http://mailpit:8025/api/v1/search', ['query' => "subject:\"{$subject}\""])
            ->json('messages_count');
        $this->assertSame(1, $found);
    }
}
