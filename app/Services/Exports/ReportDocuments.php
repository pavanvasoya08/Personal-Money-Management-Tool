<?php

namespace App\Services\Exports;

use App\Models\User;
use App\Models\WhatIfScenario;
use App\Services\Obligations\Clock;
use App\Services\Reporting\AnnualReview;
use App\Services\Reporting\Breakdown;
use App\Services\Reporting\ExpenseAnalytics;
use App\Services\Reporting\MonthComparison;
use App\Services\Reporting\ReportPeriod;
use App\Services\Reporting\SmartReport;
use App\Services\Snapshots\SnapshotFigures;
use App\Services\Snapshots\SnapshotManager;
use App\Support\Money;
use App\Support\UserTime;
use InvalidArgumentException;

/**
 * The exportable reports (MRD module 19, R-8). Each report type belongs to one permission module, whose
 * `<module>.export` key is checked when the export is requested and again when the file is built and when it is
 * downloaded. The document is built from the same report service as the screen, from the stored parameters
 * (period, grouping) only.
 */
final class ReportDocuments
{
    /** report type code => [permission module, label] */
    public const TYPES = [
        'smart_report_summary' => ['reports', 'Smart report — summary'],
        'smart_report_statement' => ['reports', 'Smart report — statement'],
        'expense_analytics' => ['analytics', 'Expense analytics'],
        'month_comparison' => ['month_comparison', 'Month-to-month comparison'],
        'annual_review' => ['annual_review', 'Annual financial review'],
        'financial_snapshot' => ['snapshots', 'Financial snapshot'],
        'what_if_scenario' => ['simulator', 'What If scenario'],
    ];

    public const FORMATS = ['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'];

    /** The parameters an export of $type may store: periods, months and groupings only, never free text. */
    public static function parameters(string $type, array $input): array
    {
        $keep = match ($type) {
            'smart_report_summary' => ['period', 'at', 'from', 'to', 'group'],
            'smart_report_statement', 'expense_analytics' => ['period', 'at', 'from', 'to'],
            'month_comparison' => ['month', 'with', 'group'],
            'annual_review' => ['type', 'year'],
            'financial_snapshot' => ['month'],
            'what_if_scenario' => ['scenario'],
            default => throw new InvalidArgumentException('Unknown report type.'),
        };
        $out = [];
        foreach ($keep as $key) {
            if (isset($input[$key]) && is_scalar($input[$key]) && preg_match('/^[A-Za-z0-9_\-]{1,26}$/', (string) $input[$key])) {
                $out[$key] = (string) $input[$key];
            }
        }

        return $out;
    }

    public function build(User $user, string $type, array $parameters): ExportDocument
    {
        $userId = (string) $user->getKey();

        return match ($type) {
            'smart_report_summary' => $this->summary($user, ReportPeriod::from($parameters, $userId), (string) ($parameters['group'] ?? 'category')),
            'smart_report_statement' => $this->statement($user, ReportPeriod::from($parameters, $userId)),
            'expense_analytics' => $this->analytics($user, ReportPeriod::from($parameters, $userId)),
            'month_comparison' => $this->comparison($user, $parameters),
            'annual_review' => $this->review($user, $parameters),
            'financial_snapshot' => $this->snapshot($user, (string) ($parameters['month'] ?? '')),
            'what_if_scenario' => $this->scenario($user, (string) ($parameters['scenario'] ?? '')),
            default => throw new InvalidArgumentException('Unknown report type.'),
        };
    }

    private function summary(User $user, ReportPeriod $period, string $group): ExportDocument
    {
        $r = app(SmartReport::class)->summary($user, $period, $group);
        $by = Breakdown::DIMENSIONS[$r['dimension']];
        $doc = new ExportDocument('Smart report', $period->period->label);
        $doc->section('Totals', [['Figure', 'text'], ['Amount', 'money']], [
            ['Income', $r['totals']['income']], ['Expenses (gross)', $r['totals']['gross_expense']], ['Refunds', $r['totals']['refunds']],
            ['Net expense', $r['totals']['expense']], ['Savings', $r['totals']['net']],
        ]);
        foreach (['income' => 'Income', 'expense' => 'Net expense'] as $kind => $label) {
            $doc->section($label.' by '.strtolower($by), [[$by, 'text'], ['Amount', 'money'], ['Share %', 'percent']],
                array_map(fn ($row) => [$row['name'], $row['amount'], $row['share']], $r[$kind]));
        }

        return $doc;
    }

    private function statement(User $user, ReportPeriod $period): ExportDocument
    {
        $report = app(SmartReport::class);
        $tz = Clock::timezone((string) $user->getKey());
        $rows = [];
        foreach ($report->statementQuery($user, $period)->lazy(500) as $t) {
            $line = SmartReport::statementLine($t, $tz);
            $rows[] = [$line['date'], $line['reference'], $line['description'], $line['type'], $line['category'], $line['holding'], $line['contact'], $line['method'], $line['status'], $line['amount']];
        }
        $totals = $report->summary($user, $period, 'category')['totals'];

        return (new ExportDocument('Statement', $period->period->label))
            ->section('Transactions', [['Date', 'text'], ['Reference', 'text'], ['Description', 'text'], ['Type', 'text'], ['Category', 'text'], ['Account or card', 'text'],
                ['Payee or payer', 'text'], ['Payment method', 'text'], ['Status', 'text'], ['Amount', 'money']], $rows,
                'Dates are in your timezone ('.$tz.'). Pending entries are listed but never counted.')
            ->section('Totals', [['Figure', 'text'], ['Amount', 'money']], [['Income', $totals['income']], ['Net expense', $totals['expense']], ['Savings', $totals['net']]]);
    }

    private function analytics(User $user, ReportPeriod $period): ExportDocument
    {
        $a = app(ExpenseAnalytics::class)->for($user, $period);
        $tz = Clock::timezone((string) $user->getKey());
        $share = fn (array $rows) => array_map(fn ($row) => [$row['name'], $row['amount'], $row['share']], $rows);
        $cols = fn (string $label) => [[$label, 'text'], ['Net expense', 'money'], ['Share %', 'percent']];

        return (new ExportDocument('Expense analytics', $period->period->label))
            ->section('Totals', [['Figure', 'text'], ['Amount', 'money']], [['Expenses (gross)', $a['totals']['gross_expense']], ['Refunds', $a['totals']['refunds']], ['Net expense', $a['totals']['expense']]])
            ->section('By main category', $cols('Category'), $share($a['categories']))
            ->section('By subcategory', $cols('Subcategory'), $share($a['subcategories']))
            ->section('By payment method', $cols('Payment method'), $share($a['methods']))
            ->section('By account or card', $cols('Account or card'), $share($a['holdings']))
            ->section('Month by month', [['Month', 'text'], ['Net expense', 'money']], array_map(fn ($m) => [$m['label'], $m['expense']], $a['months']))
            ->section('Largest expenses', [['Date', 'text'], ['Reference', 'text'], ['Description', 'text'], ['Category', 'text'], ['Amount', 'money']],
                array_map(fn ($t) => [UserTime::toLocal((string) $t->occurred_at, $tz)->format('Y-m-d'), $t->reference, (string) ($t->description ?? ''), $t->is_split ? 'Split' : (string) ($t->category ?? ''), (string) $t->amount], $a['largest']));
    }

    private function comparison(User $user, array $parameters): ExportDocument
    {
        [$month, $with] = MonthComparison::months($parameters, (string) $user->getKey());
        $c = app(MonthComparison::class)->compare($user, $month, $with, (string) ($parameters['group'] ?? 'category'));
        $cols = fn (string $first) => [[$first, 'text'], [$month->label, 'money'], [$with->label, 'money'], ['Change', 'money'], ['Change %', 'percent']];
        $rows = fn (array $list) => array_map(fn ($r) => [$r['name'], $r['current'], $r['previous'], $r['change'], $r['percent'] ?? 'new'], $list);

        return (new ExportDocument('Month-to-month comparison', $month->label.' compared with '.$with->label))
            ->section('Totals', $cols('Figure'), $rows(array_values($c['totals'])))
            ->section('Expenses by category', $cols('Category'), $rows($c['expense']))
            ->section('Income by category', $cols('Category'), $rows($c['income']))
            ->section('Financial activity', [['Entries', 'text'], [$month->label, 'count'], [$with->label, 'count'], ['Change', 'count']],
                array_map(fn ($r) => [$r['name'], $r['current'], $r['previous'], $r['change']], $c['activity']));
    }

    private function review(User $user, array $parameters): ExportDocument
    {
        $service = app(AnnualReview::class);
        $year = $service->year($parameters, (string) $user->getKey());
        $r = $service->for($user, $year['period']);
        $nw = $r['net_worth'];

        $doc = (new ExportDocument('Annual financial review', $year['period']->label.($r['running'] ? ' (so far)' : '')))
            ->section('Totals', [['Figure', 'text'], ['Amount', 'money']], [['Income', $r['totals']['income']], ['Net expense', $r['totals']['expense']], ['Savings', $r['totals']['net']]])
            ->section('Month by month', [['Month', 'text'], ['Income', 'money'], ['Net expense', 'money'], ['Savings', 'money']], array_map(fn ($m) => [$m['label'], $m['income'], $m['expense'], $m['savings']], $r['months']))
            ->section('Top expense categories', [['Category', 'text'], ['Net expense', 'money'], ['Share %', 'percent']], array_map(fn ($c) => [$c['name'], $c['amount'], $c['share']], $r['expense_categories']))
            ->section('Top income categories', [['Category', 'text'], ['Income', 'money'], ['Share %', 'percent']], array_map(fn ($c) => [$c['name'], $c['amount'], $c['share']], $r['income_categories']))
            ->section('Net worth (tracked accounts)', [['Figure', 'text'], ['Amount', 'money']], [
                ['Net worth on '.$nw['start_date'], $nw['start']], ['Net worth on '.$nw['end_date'], $nw['end']], ['Change', $nw['change']],
            ])
            ->section('Debt and interest', [['Figure', 'text'], ['Amount', 'money']], [
                ['Debt paid down (principal)', $r['debt']['principal']], ['Interest paid', $r['debt']['interest']], ['Loan fees paid', $r['debt']['fees']], ['Interest received', $r['debt']['interest_received']],
            ])
            ->section('Goals', [['Goal', 'text'], ['Target', 'money'], ['Saved at year end', 'money'], ['Added this year', 'money'], ['Progress %', 'percent']],
                array_map(fn ($g) => [$g['name'], $g['target'], $g['saved'], $g['added'], $g['progress']], $r['goals']));
        $budgetRows = [];
        foreach ($r['budgets'] as $b) {
            foreach ($b['periods'] as $p) {
                $budgetRows[] = [$b['name'], $p['label'], $p['limit'], $p['spent'], $p['remaining'], $p['over'] ? 'Over' : 'Within'];
            }
        }

        return $doc->section('Budgets', [['Budget', 'text'], ['Period', 'text'], ['Limit', 'money'], ['Spent', 'money'], ['Remaining', 'money'], ['Result', 'text']], $budgetRows,
            'Each budget period is shown on its own; budgets are never added together.');
    }

    private function snapshot(User $user, string $month): ExportDocument
    {
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m) || ! SnapshotManager::completed((string) $user->getKey(), (int) $m[1], (int) $m[2])) {
            throw new InvalidArgumentException('Unknown month.');
        }
        $manager = app(SnapshotManager::class);
        $snapshot = $manager->find($user, (int) $m[1], (int) $m[2]);
        $f = $snapshot ? (array) $snapshot->figures : app(SnapshotFigures::class)->build($user, (int) $m[1], (int) $m[2])['figures'];
        $label = SnapshotFigures::month((int) $m[1], (int) $m[2])->label;
        $a = $f['activity'];
        $ob = $f['obligations'];
        $share = fn (array $rows) => array_map(fn ($r) => [$r['name'], $r['amount'], $r['share']], $rows);
        $doc = new ExportDocument('Financial snapshot', $label.' · '.($snapshot ? 'frozen snapshot '.$snapshot->reference.', version '.$snapshot->version : 'live data, not yet frozen'));
        $doc->section('Activity', [['Figure', 'text'], ['Amount', 'money']], [
            ['Income', $a['income']], ['Expenses (gross)', $a['gross_expense']], ['Refunds', $a['refunds']], ['Net expense', $a['expense']], ['Savings', $a['savings']],
        ], $a['savings_rate'] === null ? 'No savings rate: there was no income.' : 'Savings rate '.$a['savings_rate'].'%.')
            ->section('Expenses by category', [['Category', 'text'], ['Net expense', 'money'], ['Share %', 'percent']], $share($a['expense_by_category']))
            ->section('Income by category', [['Category', 'text'], ['Income', 'money'], ['Share %', 'percent']], $share($a['income_by_category']))
            ->section('Expenses by payment method', [['Payment method', 'text'], ['Net expense', 'money'], ['Share %', 'percent']], $share($a['payment_methods']));
        $position = [];
        foreach ($f['position']['groups'] as $g) {
            foreach ($g['lines'] as $l) {
                $position[] = [$g['label'], $l['name'], $l['reference'], $l['amount']];
            }
            $position[] = [$g['label'], 'Total', '', $g['total']];
        }
        $position[] = ['Net worth (tracked accounts)', '', '', $f['position']['net_worth']];

        return $doc->section('Position at month end', [['Group', 'text'], ['Name', 'text'], ['Reference', 'text'], ['Amount', 'money']], $position)
            ->section('Obligations in the month', [['Figure', 'text'], ['Amount', 'money']], [
                ['EMI paid — principal', $ob['emi_principal_paid']], ['EMI paid — interest', $ob['emi_interest_paid']], ['Loan repayments made', $ob['loan_repayments_made']],
                ['Loan repayments received', $ob['loan_repayments_received']], ['Subscription payments', $ob['subscription_payments']], ['Overdue at month end', $ob['overdue_amount']],
            ])
            ->section('Budgets', [['Budget', 'text'], ['Period', 'text'], ['Limit', 'money'], ['Spent', 'money'], ['Remaining', 'money']],
                array_map(fn ($b) => [$b['name'], $b['period'], $b['limit'], $b['spent'], $b['remaining']], $f['planning']['budgets']))
            ->section('Goals', [['Goal', 'text'], ['Target', 'money'], ['Saved', 'money'], ['Progress %', 'percent']],
                array_map(fn ($g) => [$g['name'], $g['target'], $g['saved'], $g['progress']], $f['planning']['goals']));
    }

    private function scenario(User $user, string $id): ExportDocument
    {
        // Looked up within the user's own scenarios: another user's id is simply not found.
        $scenario = WhatIfScenario::query()->ownedBy($user)->whereKey($id)->firstOrFail();
        $r = (array) $scenario->results;
        $rows = fn (string $path) => array_map(fn ($m) => [$m['label'], $m['income'], $m['expense'], Money::add($m['emi_paid'], $m['prepaid']), $m['savings'], $m['cash'], $m['net_worth']], $r[$path]['months']);
        $cols = [['Month', 'text'], ['Income', 'money'], ['Expenses', 'money'], ['EMI paid', 'money'], ['Savings', 'money'], ['Cash', 'money'], ['Net worth', 'money']];

        return (new ExportDocument('What If scenario: '.$scenario->name, 'Hypothetical projection — not real figures'))
            ->section('This scenario', $cols, $rows('scenario'), 'A projection only: no real record was created or changed.')
            ->section('Current path (no changes)', $cols, $rows('current'));
    }
}
