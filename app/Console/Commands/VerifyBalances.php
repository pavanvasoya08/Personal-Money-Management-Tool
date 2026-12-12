<?php

namespace App\Console\Commands;

use App\Services\Finance\BalanceService;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Nightly balance check (Financial Calculation Rules): recompute every account balance and card outstanding
 * from the transactions, compare with the cached value and repair any difference. A mismatch is logged with
 * the record's reference only — never an amount, a name or anything else financial.
 */
class VerifyBalances extends Command
{
    protected $signature = 'pmm:verify-balances {--dry-run : Report differences without repairing them}';

    protected $description = 'Recompute cached account balances and card outstanding amounts and repair differences';

    public function handle(BalanceService $balances): int
    {
        $mismatches = 0;
        $checked = 0;

        foreach (['accounts' => 'current_balance', 'cards' => 'current_outstanding'] as $table => $column) {
            DB::table($table)->whereNull('deleted_at')->orderBy('id')->select(['id', 'user_id', 'reference'])
                ->chunkById(200, function ($rows) use ($balances, $table, $column, &$mismatches, &$checked): void {
                    foreach ($rows as $row) {
                        $checked++;
                        $fixed = DB::transaction(function () use ($balances, $table, $column, $row): bool {
                            $table === 'accounts' ? $balances->lock([$row->id], []) : $balances->lock([], [$row->id]);
                            $stored = (string) DB::table($table)->where('id', $row->id)->value($column);
                            $expected = $table === 'accounts' ? $balances->expectedAccountBalance($row->id) : $balances->expectedCardOutstanding($row->id);
                            if ($expected === null || Money::normalize($stored) === Money::normalize($expected)) {
                                return false;
                            }
                            if (! $this->option('dry-run')) {
                                $table === 'accounts' ? $balances->recalculateAccount($row->id) : $balances->recalculateCard($row->id);
                            }

                            return true;
                        });
                        if ($fixed) {
                            $mismatches++;
                            Log::warning('Cached balance did not match its transactions.', [
                                'table' => $table, 'reference' => $row->reference, 'user_id' => $row->user_id, 'repaired' => ! $this->option('dry-run'),
                            ]);
                        }
                    }
                });
        }

        $this->info("Checked {$checked} accounts and cards; {$mismatches} ".($mismatches === 1 ? 'difference' : 'differences').($this->option('dry-run') ? ' found.' : ' repaired.'));

        return self::SUCCESS;
    }
}
