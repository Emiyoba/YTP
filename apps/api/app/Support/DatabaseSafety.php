<?php

namespace App\Support;

use App\Support\GuardedCommands\GuardedFreshCommand;
use App\Support\GuardedCommands\GuardedRefreshCommand;
use App\Support\GuardedCommands\GuardedResetCommand;
use App\Support\GuardedCommands\GuardedWipeCommand;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\WipeCommand;
use RuntimeException;

/**
 * Guard against destructive database commands on anything but an approved
 * test database (incident 2026-11-28, D-073).
 *
 * `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` run only
 * when BOTH APP_ENV is `testing` AND the target database name is in
 * config('database.destructive_commands.allowed_databases') (initially
 * `ytp_test`). Otherwise they abort before any database operation, by two
 * independent layers:
 *  1. Laravel's prohibit switch on each command, set at boot from the
 *     environment and the default connection's database;
 *  2. guarded subclasses of the four commands (bound in the container) that
 *     check the actual target, including a `--database=` connection, at the
 *     very start of handle().
 * `--env=testing` alone is not enough: the database name must match too.
 */
final class DatabaseSafety
{
    /** @var list<string> */
    public const DESTRUCTIVE_COMMANDS = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe'];

    /** Why a destructive command must not run, or null when it may. */
    public static function refusal(string $environment, ?string $database, array $allowed): ?string
    {
        if ($environment !== 'testing') {
            return "Destructive database commands are blocked: APP_ENV is [{$environment}], not [testing].";
        }
        if ($database === null || $database === '' || ! in_array($database, $allowed, true)) {
            return 'Destructive database commands are blocked: database ['.($database ?? '').'] is not an approved test database ('.implode(', ', $allowed).').';
        }

        return null;
    }

    /** Throws unless a destructive command may target $connection (null = default connection). */
    public static function assertAllowed(Application $app, ?string $connection): void
    {
        $config = $app['config'];
        $connection = $connection !== null && $connection !== '' ? $connection : (string) $config->get('database.default');
        $database = $config->get("database.connections.{$connection}.database");
        $reason = self::refusal($app->environment(), is_string($database) ? $database : null, self::allowed($app));

        if ($reason !== null) {
            throw new RuntimeException($reason);
        }
    }

    /** Layer 1: the framework's prohibit switch, from the environment and the default connection. */
    public static function apply(Application $app): void
    {
        $config = $app['config'];
        $default = $config->get('database.connections.'.$config->get('database.default').'.database');
        $prohibit = self::refusal($app->environment(), is_string($default) ? $default : null, self::allowed($app)) !== null;

        foreach ([FreshCommand::class, RefreshCommand::class, ResetCommand::class, WipeCommand::class] as $command) {
            $command::prohibit($prohibit);
        }
    }

    /** Layer 2: replace the four framework commands with guarded subclasses. */
    public static function register(Application $app): void
    {
        $app->extend(FreshCommand::class, fn ($command, $app) => new GuardedFreshCommand($app['migrator']));
        $app->extend(RefreshCommand::class, fn () => new GuardedRefreshCommand);
        $app->extend(ResetCommand::class, fn ($command, $app) => new GuardedResetCommand($app['migrator']));
        $app->extend(WipeCommand::class, fn () => new GuardedWipeCommand);
    }

    /** @return list<string> */
    private static function allowed(Application $app): array
    {
        return array_values((array) $app['config']->get('database.destructive_commands.allowed_databases', []));
    }
}
