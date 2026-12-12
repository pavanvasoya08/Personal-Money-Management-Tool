<?php

namespace Tests;

use App\Support\DisposableDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Base for tests that touch the database. Every run uses its own temporary database pmm_autotest_<random>,
 * created with the disposable marker by tests/bootstrap.php and dropped when the run ends. Before the first
 * migrate:fresh this class verifies the environment is "testing", the name matches that pattern and the marker
 * is present, so pmm_development (or any other database) can never be wiped by a test.
 */
abstract class DatabaseTestCase extends TestCase
{
    use CreatesFixtures;
    use RefreshDatabase {
        refreshTestDatabase as protected baseRefreshTestDatabase;
    }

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

        if (! app()->environment('testing') || ! preg_match('/^pmm_autotest_[a-f0-9]{8}$/', (string) $database) || ! DisposableDatabase::isMarked($connection)) {
            throw new RuntimeException(sprintf(
                'Refusing to run database tests: "%s" (%s) is not the temporary marked database created by tests/bootstrap.php.',
                $database,
                app()->environment(),
            ));
        }
    }
}
