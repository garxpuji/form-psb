<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Local database from phpunit.xml, and the in-memory SQLite database used by CI. */
    private const SAFE_DATABASES = ['form_psb_testing', ':memory:'];

    /**
     * Runs before RefreshDatabase, so an unsafe database is rejected before it can be wiped.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->ensureSafeDatabase($app);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Page tests must not depend on built assets; CI builds them after the test suite.
        $this->withoutVite();
    }

    private function ensureSafeDatabase(Application $app): void
    {
        // Read from the connection, not the config, so a DB_URL override is included. This does not connect.
        $database = $app->make('db')->connection()->getDatabaseName();

        if (in_array($database, self::SAFE_DATABASES, true)) {
            return;
        }

        $hint = $app->configurationIsCached()
            ? 'Config sedang di-cache sehingga phpunit.xml diabaikan. Jalankan "php artisan config:clear" atau "composer test".'
            : 'Periksa DB_DATABASE dan DB_URL di phpunit.xml serta environment terminal.';

        throw new RuntimeException("Test dihentikan: database \"{$database}\" bukan database testing. {$hint}");
    }
}
