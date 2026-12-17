<?php

namespace App\Services\Exports;

use App\Models\Transaction;
use App\Models\User;
use App\Models\WhatIfScenario;
use App\Services\Finance\TransactionFilters;
use App\Services\Logging\AuditLogger;
use App\Services\Logging\LogQueries;
use App\Services\Notes\TagSync;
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
use App\View\Display;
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
        // Phase 14: logs. The same queries as the screens (LogQueries); administrators get the approved four fields.
        'my_activity' => ['my_activity', 'My Activity Log'],
        // Phase 15: the Transactions list with its filters (direct export).
        'transactions' => ['transactions', 'Transactions'],
        'admin_activity' => ['admin.activity', 'User activity log'],
        'admin_audit' => ['admin.audit', 'Audit log'],
    ];

    public const FORMATS = ['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'];

    /** The parameters an export of $type may store: periods, months and groupings only, never free text. */
    public static function parameters(string $type, array $input): array
    {
        if ($type === 'transactions') {
            // The list filters, each checked against its own pattern (TransactionFilters).
            return array_filter(TransactionFilters::normalise($input), fn ($v) => $v !== null);
        }
        $keep = match ($type) {
            'smart_report_summary' => ['period', 'at', 'from', 'to', 'group'],
            'smart_report_statement', 'expense_analytics' => ['period', 'at', 'from', 'to'],
            'month_comparison' => ['month', 'with', 'group'],
            'annual_review' => ['type', 'year'],
            'financial_snapshot' => ['month'],
            'what_if_scenario' => ['scenario'],
            'my_activity' => ['area', 'result', 'from', 'to'],
            'admin_activity', 'admin_audit' => ['event', 'from', 'to'],
            default => throw new InvalidArgumentException('Unknown report type.'),
        };
        $out = [];
        foreach ($keep as $key) {
            if (isset($input[$key]) && is_scalar($input[$key]) && preg_match('/^[A-Za-z0-9_.\-]{1,60}$/', (string) $input[$key])) {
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
            'my_activity' => $this->myActivity($user, $parameters),
            'transactions' => $this->transactions($user, $parameters),
            'admin_activity' => $this->adminActivity($user, $parameters),
            'admin_audit' => $this->adminAudit($user, $parameters),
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

    private function myActivity(User $user, array $parameters): ExportDocument
    {
        $tz = Clock::timezone((string) $user->getKey());
        $rows = [];
        foreach (app(LogQueries::class)->myActivity($user, $parameters)->orderByDesc('created_at')->orderByDesc('seq')->lazy(500) as $r) {
            $fields = json_decode((string) $r->changes, true)['fields'] ?? [];
            $rows[] = [UserTime::toLocal((string) $r->created_at, $tz)->format('Y-m-d H:i'), (string) $r->reference, ucfirst(str_replace(['_', '.'], ' ', (string) $r->module)),
                (string) $r->description, (string) ($r->record_reference ?? ''), implode(', ', (array) $fields), ucfirst((string) $r->result), (string) ($r->ip_address ?? '')];
        }

        return (new ExportDocument('My Activity Log', self::range($parameters)))
            ->section('Activity', [['When', 'text'], ['Reference', 'text'], ['Area', 'text'], ['Activity', 'text'], ['Record', 'text'], ['Fields changed', 'text'], ['Result', 'text'], ['IP address', 'text']], $rows,
                'Times are in your timezone ('.$tz.'). Values are never stored in the log, only which fields changed.');
    }

    /** The approved four fields only (A1-14): event, user, time, safe reference. */
    private function adminActivity(User $user, array $parameters): ExportDocument
    {
        $tz = Clock::timezone((string) $user->getKey());
        $rows = [];
        foreach (app(LogQueries::class)->adminActivity($user, $parameters)->orderByDesc('v.created_at')->lazy(500) as $r) {
            $rows[] = [UserTime::toLocal((string) $r->created_at, $tz)->format('Y-m-d H:i'), Display::event((string) $r->event), (string) $r->user_reference, (string) $r->user_full_name, (string) ($r->safe_reference ?? '')];
        }
        app(AuditLogger::class)->log('admin.activity_exported', $user, null, 'logs', ['rows' => count($rows)]);

        return (new ExportDocument('User activity log', self::range($parameters)))
            ->section('Events', [['When', 'text'], ['Event', 'text'], ['Account reference', 'text'], ['Account name', 'text'], ['Record', 'text']], $rows, 'Times are in your timezone ('.$tz.').');
    }

    private function adminAudit(User $user, array $parameters): ExportDocument
    {
        $tz = Clock::timezone((string) $user->getKey());
        $rows = [];
        foreach (app(LogQueries::class)->adminAudit($user, $parameters)->orderByDesc('a.created_at')->lazy(500) as $r) {
            $rows[] = [UserTime::toLocal((string) $r->created_at, $tz)->format('Y-m-d H:i'), (string) $r->reference, Display::event((string) $r->event),
                trim(($r->actor_name ?? ($r->actor_type === 'system' ? 'System' : '')).' '.($r->actor_reference ?? '')), trim(($r->subject_name ?? '').' '.($r->subject_reference ?? '')), (string) ($r->record_reference ?? '')];
        }
        app(AuditLogger::class)->log('admin.audit_exported', $user, null, 'logs', ['rows' => count($rows)]);

        return (new ExportDocument('Audit log', self::range($parameters)))
            ->section('Entries', [['When', 'text'], ['Reference', 'text'], ['Event', 'text'], ['By', 'text'], ['Account', 'text'], ['Record', 'text']], $rows, 'Times are in your timezone ('.$tz.').');
    }

    /** The Transactions list as filtered on screen (newest first), with totals of its completed rows by type. */
    private function transactions(User $user, array $parameters): ExportDocument
    {
        $tz = Clock::timezone((string) $user->getKey());
        $filters = TransactionFilters::normalise($parameters);
        $query = Transaction::query()->ownedBy($user)
            ->with(['category.parent', 'paymentMethod', 'splits.category',
                'contact' => fn ($q) => $q->withTrashed(), 'sourceAccount' => fn ($q) => $q->withTrashed(), 'destinationAccount' => fn ($q) => $q->withTrashed(),
                'sourceCard' => fn ($q) => $q->withTrashed(), 'destinationCard' => fn ($q) => $q->withTrashed()]);
        TransactionFilters::apply($user, $query, $filters)->orderByDesc('occurred_at')->orderByDesc('id');
        $rows = [];
        $totals = [];
        $ids = [];
        foreach ($query->lazy(500) as $t) {
            $line = SmartReport::statementLine($t, $tz);
            $ids[] = (string) $t->getKey();
            $rows[] = [$line['date'], $line['reference'], $line['description'], $line['type'], $line['category'], $line['holding'], $line['contact'], $line['method'], $line['status'], (string) $t->amount];
            if ($t->status->value === 'completed') {
                $label = $t->type->label();
                $totals[$label] = Money::add($totals[$label] ?? '0.00', (string) $t->amount);
            }
        }
        // MIS-001: tags as one column, looked up in chunks.
        $tagNames = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $tagNames += TagSync::namesFor((string) $user->getKey(), 'transaction', $chunk);
        }
        foreach ($rows as $i => $row) {
            $rows[$i][] = implode(', ', $tagNames[$ids[$i]] ?? []);
        }
        $applied = collect($filters)->filter()->keys()->map(fn ($k) => str_replace('_', ' ', $k))->implode(', ');
        ksort($totals);

        return (new ExportDocument('Transactions', count($rows).' '.(count($rows) === 1 ? 'transaction' : 'transactions').($applied !== '' ? ' · filtered by '.$applied : ' · all')))
            ->section('Transactions', [['Date', 'text'], ['Reference', 'text'], ['Description', 'text'], ['Type', 'text'], ['Category', 'text'], ['Account or card', 'text'],
                ['Payee or payer', 'text'], ['Payment method', 'text'], ['Status', 'text'], ['Amount', 'money'], ['Tags', 'text']], $rows,
                'Dates are in your timezone ('.$tz.'). The same filters as the Transactions list; records in the Recycle Bin are not included.')
            ->section('Totals of completed transactions', [['Type', 'text'], ['Amount', 'money']], array_map(fn ($k, $v) => [$k, $v], array_keys($totals), $totals),
                'Sums by type only. Transfers move money between your own accounts and cards; they are not income or expense.');
    }

    private static function range(array $parameters): string
    {
        $from = $parameters['from'] ?? null;
        $to = $parameters['to'] ?? null;

        return match (true) {
            $from && $to => $from.' to '.$to,
            (bool) $from => 'From '.$from,
            (bool) $to => 'Up to '.$to,
            default => 'All dates',
        };
    }
}
