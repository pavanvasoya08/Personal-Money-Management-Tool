<?php

namespace Tests;

use App\Support\DisposableDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Base for tests that touch the database. Every run WIPES and rebuilds the test database (migrate:fresh).
 * Before that it verifies the environment is "testing", the database is the one phpunit.xml names, and the
 * database carries the 'pmm:disposable-test-database' marker comment. Anything else stops the run before
 * data could be touched.
 *
 * Owner decision (Phase 4): tests run on the local pmm_development database, which the owner has marked as
 * disposable. It must never hold data worth keeping.
 * The schema is built by the real migrations and the reference seeders.
 */
abstract class DatabaseTestCase extends TestCase
{
    use RefreshDatabase {
        refreshTestDatabase as protected baseRefreshTestDatabase;
    }
    use CreatesFixtures;

    /** Seed the system reference data (DatabaseSeeder) after migrating. */
    protected bool $seed = true;

    /** migrate:fresh must also drop the two approved views. */
    protected bool $dropViews = true;

    protected function refreshTestDatabase(): void
    {
        self::assertDisposableTestDatabase();
        $this->baseRefreshTestDatabase();
    }

    public static function assertDisposableTestDatabase(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        if (! app()->environment('testing') || $database !== (string) env('DB_DATABASE') || ! DisposableDatabase::isMarked($connection)) {
            throw new RuntimeException(sprintf(
                'Refusing to run database tests: "%s" (%s) is not the marked disposable test database named in phpunit.xml.',
                $database,
                app()->environment(),
            ));
        }
    }
}
