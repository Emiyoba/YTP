<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase migrates once per run (migrate:fresh --seed), so the
     * reference data from DatabaseSeeder (roles and permissions only) is
     * present for every test, whichever class runs first.
     */
    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Safety net: RefreshDatabase wipes the database, so never run tests
        // against anything that is not a dedicated *_test database.
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against non-test database [{$database}].");
        }
    }
}
