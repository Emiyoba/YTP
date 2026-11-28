<?php

namespace Tests\Feature;

use App\Support\DatabaseSafety;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * D-073: destructive database commands only with APP_ENV=testing AND an
 * approved test database. The "probe" connections below point at an
 * unreachable host, so even a guard failure could never touch a real
 * database: a command that got past the guard fails to connect instead.
 */
class DatabaseSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.pgsql');
        config([
            'database.connections.probe_dev' => array_merge($base, ['host' => 'unreachable.invalid', 'database' => 'ytp']),
            'database.connections.probe_prod' => array_merge($base, ['host' => 'unreachable.invalid', 'database' => 'ytp_production']),
            'database.connections.probe_test' => array_merge($base, ['host' => 'unreachable.invalid', 'database' => 'ytp_test']),
        ]);
    }

    protected function tearDown(): void
    {
        // Restore the real decision for this (testing, ytp_test) process.
        DatabaseSafety::apply($this->app);
        parent::tearDown();
    }

    /** @return array<string, array{string, ?string, bool}> */
    public static function decisions(): array
    {
        return [
            'testing + ytp_test' => ['testing', 'ytp_test', true],
            'testing + dev database' => ['testing', 'ytp', false],
            'testing + production database' => ['testing', 'ytp_production', false],
            'testing + other *_test database' => ['testing', 'other_test', false],
            'testing + empty name' => ['testing', '', false],
            'testing + no name' => ['testing', null, false],
            'local + ytp_test' => ['local', 'ytp_test', false],
            'local + dev database' => ['local', 'ytp', false],
            'production + ytp_test' => ['production', 'ytp_test', false],
            'production + production database' => ['production', 'ytp', false],
        ];
    }

    #[DataProvider('decisions')]
    public function test_both_conditions_are_required(string $env, ?string $database, bool $allowed): void
    {
        $this->assertSame($allowed, DatabaseSafety::refusal($env, $database, ['ytp_test']) === null);
    }

    public function test_the_approved_list_is_exactly_ytp_test_and_not_environment_driven(): void
    {
        $this->assertSame(['ytp_test'], config('database.destructive_commands.allowed_databases'));
        $this->assertStringNotContainsString('env(', $this->allowedListSource());
    }

    /** @return array<string, array{string}> */
    public static function commands(): array
    {
        return array_combine(DatabaseSafety::DESTRUCTIVE_COMMANDS, array_map(fn ($c) => [$c], DatabaseSafety::DESTRUCTIVE_COMMANDS));
    }

    #[DataProvider('commands')]
    public function test_a_development_or_production_connection_is_refused_before_connecting(string $command): void
    {
        foreach (['probe_dev', 'probe_prod'] as $connection) {
            try {
                Artisan::call($command, ['--database' => $connection, '--force' => true]);
                $this->fail("{$command} on {$connection} was not refused");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('is not an approved test database', $e->getMessage());
            }
        }
    }

    #[DataProvider('commands')]
    public function test_the_approved_test_database_passes_the_guard(string $command): void
    {
        // Past the guard, the probe's unreachable host makes the command fail to connect.
        try {
            Artisan::call($command, ['--database' => 'probe_test', '--force' => true]);
            $this->fail('expected a connection failure');
        } catch (Throwable $e) {
            $this->assertStringNotContainsString('Destructive database commands are blocked', $e->getMessage());
        }
    }

    #[DataProvider('commands')]
    public function test_outside_the_testing_environment_every_destructive_command_refuses_to_start(string $command): void
    {
        $tables = $this->tableCount();
        foreach (['local', 'production'] as $env) {
            $this->app['env'] = $env;
            DatabaseSafety::apply($this->app);

            try {
                $exit = Artisan::call($command, ['--force' => true]);
                $this->assertSame(1, $exit, "{$command} in {$env} must not succeed");
                $this->assertStringContainsString('prohibited', strtolower(Artisan::output()));
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('APP_ENV is', $e->getMessage());
            }
        }
        $this->app['env'] = 'testing';
        $this->assertSame($tables, $this->tableCount(), 'no table was dropped');
    }

    public function test_non_destructive_commands_are_unaffected(): void
    {
        $this->app['env'] = 'local';
        DatabaseSafety::apply($this->app);
        $this->assertSame(0, Artisan::call('migrate:status'));
    }

    private function tableCount(): int
    {
        return (int) DB::selectOne("select count(*) as n from information_schema.tables where table_schema = 'public'")->n;
    }

    private function allowedListSource(): string
    {
        $source = (string) file_get_contents(config_path('database.php'));
        preg_match("/'destructive_commands' => \[(.*?)\],/s", $source, $m);

        return $m[1] ?? '';
    }
}
