<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Destructive database commands (migrate:fresh, migrate:refresh, migrate:reset, db:wipe — and therefore
 * RefreshDatabase in tests) are allowed only on a database that carries this marker comment:
 *
 *     CREATE DATABASE pmm_test ... COMMENT 'pmm:disposable-test-database';
 *
 * A database name (for example "..._test") is never enough. Real data is never marked.
 */
final class DisposableDatabase
{
    public const MARKER = 'pmm:disposable-test-database';

    public static function isMarked(ConnectionInterface $connection): bool
    {
        try {
            $row = $connection->selectOne(
                'SELECT SCHEMA_COMMENT AS comment FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()'
            );

            return $row !== null && $row->comment === self::MARKER;
        } catch (Throwable) {
            return false;
        }
    }
}
