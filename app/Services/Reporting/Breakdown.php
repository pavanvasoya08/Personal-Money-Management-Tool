<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\Finance\CategoryTotals;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\ObligationLinks;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Income or net expense for a period, grouped one way (Financial Calculation Rules, "Reports, analytics and
 * comparisons"): by main category, subcategory, account or card, contact or payment method. The one place
 * grouped figures come from, so smart reports, analytics, comparisons, the annual review and the dashboard
 * agree. The groups of any dimension always add up to PeriodTotals' income or net expense for the same period.
 *
 * - expense = completed expenses − completed refunds + interest and fee parts of loan and EMI payments
 *   (D-08: a refund reduces the period it is received in); income = completed income + interest received
 * - categories come from CategoryTotals (split rows, refunds in proportion, the Interest Paid, Loan Fees and
 *   Interest Received system categories); "main category" adds each subcategory into its parent
 * - a refund belongs to the account or card it was paid into, and to its own contact and payment method or
 *   else its expense's
 * - anything a dimension cannot place (an EMI-funded purchase has no account or card, an entry has no contact)
 *   is shown as one "not recorded" group rather than left out
 */
final class Breakdown
{
    public const DIMENSIONS = [
        'category' => 'Main category',
        'subcategory' => 'Subcategory',
        'holding' => 'Account or card',
        'contact' => 'Payee or payer',
        'payment_method' => 'Payment method',
    ];

    private const NOT_RECORDED = [
        'category' => 'Not categorised',
        'subcategory' => 'Not categorised',
        'holding' => 'Not from an account or card',
        'contact' => 'No payee or payer',
        'payment_method' => 'Not recorded',
    ];

    public function __construct(private readonly CategoryTotals $categories, private readonly PeriodTotals $totals) {}

    /**
     * @param  string  $kind  'income' or 'expense' (net expense)
     * @return list<array{key: string, name: string, amount: string, share: string}> largest first; share is % of
     *                                                                               the total (one decimal)
     */
    public function for(User $user, string $kind, string $dimension, string $fromDate, string $toDate): array
    {
        $dimension = array_key_exists($dimension, self::DIMENSIONS) ? $dimension : 'category';
        $sums = in_array($dimension, ['category', 'subcategory'], true)
            ? $this->byCategory($user, $kind, $dimension === 'category', $fromDate, $toDate)
            : $this->byColumn($user, $kind, $dimension, $fromDate, $toDate);

        $period = $this->totals->forPeriod($user, $fromDate, $toDate);
        $total = $kind === 'income' ? $period['income'] : $period['expense'];
        $placed = array_reduce($sums, fn (string $s, string $v) => Money::add($s, $v), '0.00');
        $left = Money::subtract($total, $placed);
        if (Money::compare($left, '0') !== 0) {
            $sums[''] = Money::add($sums[''] ?? '0.00', $left);
        }

        $names = $this->names($user, $dimension, array_filter(array_keys($sums), fn ($k) => $k !== ''));
        $rows = [];
        foreach ($sums as $key => $amount) {
            if (Money::compare($amount, '0') === 0) {
                continue;
            }
            $rows[] = [
                'key' => (string) $key,
                'name' => $key === '' ? self::NOT_RECORDED[$dimension] : ($names[$key] ?? 'Unknown'),
                'amount' => $amount,
                'share' => Money::compare($total, '0') > 0 ? Money::percentOfDecimal($amount, $total) : '0.0',
            ];
        }
        usort($rows, fn ($a, $b) => Money::compare($b['amount'], $a['amount']) ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    /** @return array<string, string> */
    private function byCategory(User $user, string $kind, bool $mainOnly, string $from, string $to): array
    {
        $byCategory = $this->categories->forPeriod($user, $kind === 'income' ? 'income' : 'expense', $from, $to);
        if (! $mainOnly) {
            return $byCategory;
        }
        $parents = DB::table('categories')->where('user_id', $user->getKey())->whereIn('id', array_keys($byCategory))->pluck('parent_id', 'id');
        $sums = [];
        foreach ($byCategory as $id => $amount) {
            $key = (string) ($parents[$id] ?? $id);
            $sums[$key] = Money::add($sums[$key] ?? '0.00', $amount);
        }

        return $sums;
    }

    /** @return array<string, string> */
    private function byColumn(User $user, string $kind, string $dimension, string $fromDate, string $toDate): array
    {
        $userId = (string) $user->getKey();
        $tz = Clock::timezone($userId);
        $from = UserTime::localDayStartUtc($fromDate, $tz)->format('Y-m-d H:i:s');
        $to = UserTime::localDayStartUtc((new DateTimeImmutable($toDate))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');

        $own = match ($dimension) {
            'holding' => "CASE WHEN t.source_card_id IS NOT NULL THEN CONCAT('card:', t.source_card_id) WHEN t.source_account_id IS NOT NULL THEN CONCAT('account:', t.source_account_id) END",
            'contact' => 't.contact_id',
            default => 't.payment_method_id',
        };
        // A refund falls back to its expense's contact and payment method; its account or card is its own.
        $key = $dimension === 'holding' ? $own : "CASE WHEN t.type = 'refund' THEN COALESCE({$own}, ".str_replace('t.', 'p.', $own).") ELSE {$own} END";

        $types = $kind === 'income' ? ['income'] : ['expense', 'refund'];
        $rows = DB::table('transactions as t')->where('t.user_id', $userId)->whereNull('t.deleted_at')->where('t.status', 'completed')
            ->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $to)->whereIn('t.type', $types)
            ->leftJoin('transactions as p', fn ($j) => $j->on('p.id', '=', 't.refund_of_transaction_id')->on('p.user_id', '=', 't.user_id'))
            ->groupByRaw($key)->selectRaw("{$key} AS k, SUM(CASE WHEN t.type = 'refund' THEN -t.amount ELSE t.amount END) AS total")->get();
        $parts = ObligationLinks::live($userId)->where('t.type', $kind === 'income' ? 'obligation_in' : 'obligation_out')
            ->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $to)
            ->groupByRaw($own)->selectRaw("{$own} AS k, SUM(".($kind === 'income' ? 'op.interest_part' : 'op.interest_part + op.fee_part').') AS total')->get();

        $sums = [];
        foreach ($rows->concat($parts) as $row) {
            $k = (string) ($row->k ?? '');
            $sums[$k] = Money::add($sums[$k] ?? '0.00', (string) $row->total);
        }

        return $sums;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function names(User $user, string $dimension, array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $userId = (string) $user->getKey();

        return match ($dimension) {
            'category', 'subcategory' => DB::table('categories as c')->leftJoin('categories as p', 'p.id', '=', 'c.parent_id')
                ->where('c.user_id', $userId)->whereIn('c.id', $keys)->get(['c.id', 'c.name', 'p.name as parent'])
                ->mapWithKeys(fn ($c) => [$c->id => ($dimension === 'subcategory' && $c->parent ? $c->parent.' › ' : '').$c->name])->all(),
            'holding' => DB::table('accounts')->where('user_id', $userId)->whereIn('id', array_map(fn ($k) => substr($k, 8), array_filter($keys, fn ($k) => str_starts_with($k, 'account:'))))
                ->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['account:'.$id => $n])
                ->merge(DB::table('cards')->where('user_id', $userId)->whereIn('id', array_map(fn ($k) => substr($k, 5), array_filter($keys, fn ($k) => str_starts_with($k, 'card:'))))
                    ->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['card:'.$id => $n]))->all(),
            'contact' => DB::table('contacts')->where('user_id', $userId)->whereIn('id', $keys)->pluck('name', 'id')->all(),
            default => DB::table('payment_methods')->whereIn('id', $keys)->pluck('name', 'id')->all(),
        };
    }
}
