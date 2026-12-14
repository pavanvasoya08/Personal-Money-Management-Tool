<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9 correction of a Phase 8 value: the Schema Document lists budgets.period_type as monthly, quarterly,
 * yearly, financial_year, custom. Phase 8 stored a calendar-year budget as "calendar_year"; it is renamed to the
 * approved "yearly". Same meaning (1 January to 31 December); no row is added or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('budgets')->where('period_type', 'calendar_year')->update(['period_type' => 'yearly']);
    }

    public function down(): void
    {
        DB::table('budgets')->where('period_type', 'yearly')->update(['period_type' => 'calendar_year']);
    }
};
