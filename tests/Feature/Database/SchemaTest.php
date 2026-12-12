<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/**
 * The Laravel migrations must build exactly the approved Phase 3 schema. The full object-by-object comparison
 * is database/sql/tests/parity.php; these checks keep the headline counts under the PHPUnit suite.
 */
class SchemaTest extends DatabaseTestCase
{
    private function schemaObjectCount(string $sql): int
    {
        return (int) DB::selectOne($sql, [DB::getDatabaseName()])->n;
    }

    public function test_approved_object_counts(): void
    {
        $this->assertSame(64, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' AND table_name <> 'migrations'"));
        $this->assertSame(2, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.views WHERE table_schema = ?"));
        $this->assertSame(3, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = ? AND table_type = 'SEQUENCE'"));
        $this->assertSame(21, $this->schemaObjectCount('SELECT COUNT(*) n FROM information_schema.triggers WHERE trigger_schema = ?'));
        $this->assertSame(4, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.routines WHERE routine_schema = ? AND routine_type = 'PROCEDURE'"));
        $this->assertSame(105, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.table_constraints WHERE constraint_schema = ? AND constraint_type = 'FOREIGN KEY'"));
        $this->assertSame(67, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.check_constraints WHERE constraint_schema = ?"));
    }

    public function test_every_approved_table_is_innodb_utf8mb4_unicode(): void
    {
        $this->assertSame(0, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' AND table_name <> 'migrations' AND (engine <> 'InnoDB' OR table_collation <> 'utf8mb4_unicode_ci')"));
    }

    public function test_no_float_columns_and_money_is_decimal_15_2(): void
    {
        $this->assertSame(0, $this->schemaObjectCount("SELECT COUNT(*) n FROM information_schema.columns WHERE table_schema = ? AND data_type IN ('float', 'double', 'real')"));
        $this->assertSame('decimal(15,2)', DB::selectOne("SELECT column_type t FROM information_schema.columns WHERE table_schema = ? AND table_name = 'transactions' AND column_name = 'amount'", [DB::getDatabaseName()])->t);
    }

    public function test_the_session_runs_strict_and_in_utc(): void
    {
        $row = DB::selectOne('SELECT @@session.time_zone tz, @@session.sql_mode mode');
        $this->assertSame('+00:00', $row->tz);
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $row->mode);
    }
}
