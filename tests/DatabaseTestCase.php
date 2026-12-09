<?php

namespace Tests;

use App\Support\DisposableDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Base for tests that touch the database. Before the first migrate:fresh it verifies that the connection
 * really points at the disposable test database: environment "testing", database "pmm_test", and the
 * 'pmm:disposable-test-database' marker comment. Anything else stops the run before data could be touched.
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

        if (! app()->environment('testing') || $database !== 'pmm_test' || ! DisposableDatabase::isMarked($connection)) {
            throw new RuntimeException(sprintf(
                'Refusing to run database tests: expected the marked disposable database "pmm_test" in the testing environment, got "%s" (%s).',
                $database,
                app()->environment(),
            ));
        }
    }
}
