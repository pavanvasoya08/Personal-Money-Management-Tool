<?php

namespace App\Services\Reporting;

use App\Models\Loan;
use App\Models\User;
use App\Services\Finance\BalanceService;
use App\Services\Obligations\Clock;
use App\Services\Obligations\LoanLedger;
use App\Services\Obligations\ObligationLinks;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Net Worth (Tracked Accounts) — Financial Calculation Rules, "Net worth" (D-10). The one place net worth and the
 * current-position balances are worked out, so the dashboard, the Net Worth page and later reports agree.
 *
 *   assets      = bank and cash balances (include_in_net_worth = 1; an overdrawn account is a negative asset)
 *                 + prepaid card balances + credit cards in credit (negative outstanding)
 *                 + receivables (outstanding principal on money lent)
 *   liabilities = credit card outstanding + outstanding principal on money borrowed
 *                 + outstanding principal on EMI plans, except card EMI plans (the card already holds that debt)
 *
 * Liabilities use outstanding principal: future interest is not a debt until it falls due. Closed accounts and
 * cards keep counting their remaining balance. Written-off loans count as zero (D-09). Records in the Recycle
 * Bin do not count. Debit cards hold no money of their own (their account does). Only the user's own records.
 */
final class NetWorth
{
    /** Group keys, in display order, with their labels and side. */
    public const GROUPS = [
        'bank' => ['Bank accounts', 'asset'],
        'cash' => ['Cash', 'asset'],
        'prepaid' => ['Prepaid cards', 'asset'],
        'card_credit' => ['Credit cards in credit', 'asset'],
        'receivables' => ['Receivables (money lent)', 'asset'],
        'card_outstanding' => ['Credit card outstanding', 'liability'],
        'payables' => ['Payables (money borrowed)', 'liability'],
        'emi' => ['EMI outstanding principal', 'liability'],
    ];

    /**
     * @return array{assets: string, liabilities: string, net_worth: string,
     *               groups: array<string, array{label: string, side: string, total: string, lines: list<array<string, mixed>>}>,
     *               excluded: list<array<string, mixed>>}
     */
    public function for(User $user): array
    {
        $userId = (string) $user->getKey();
        $groups = [];
        foreach (self::GROUPS as $key => [$label, $side]) {
            $groups[$key] = ['label' => $label, 'side' => $side, 'total' => '0.00', 'lines' => []];
        }
        $excluded = [];
        $add = function (string $group, array $line) use (&$groups): void {
            $groups[$group]['lines'][] = $line;
            $groups[$group]['total'] = Money::add($groups[$group]['total'], $line['amount']);
        };

        $accounts = DB::table('accounts')->where('user_id', $userId)->whereNull('deleted_at')->orderBy('name')
            ->get(['id', 'reference', 'name', 'account_type', 'current_balance', 'status', 'include_in_net_worth']);
        foreach ($accounts as $a) {
            $line = ['type' => 'account', 'id' => $a->id, 'name' => $a->name, 'reference' => $a->reference, 'route' => 'workspace.accounts.show', 'amount' => Money::normalize((string) $a->current_balance), 'note' => $a->status === 'closed' ? 'Closed' : null];
            if (! $a->include_in_net_worth) {
                $excluded[] = $line;

                continue;
            }
            $add($a->account_type === 'cash' ? 'cash' : 'bank', $line);
        }

        $cards = DB::table('cards')->where('user_id', $userId)->whereNull('deleted_at')->whereIn('card_type', ['credit', 'prepaid'])->orderBy('name')
            ->get(['id', 'reference', 'name', 'card_type', 'current_outstanding', 'status']);
        foreach ($cards as $c) {
            $outstanding = Money::normalize((string) $c->current_outstanding);
            $line = ['type' => 'card', 'id' => $c->id, 'name' => $c->name, 'reference' => $c->reference, 'route' => 'workspace.cards.show', 'note' => $c->status === 'closed' ? 'Closed' : null];
            if ($c->card_type === 'prepaid') {
                // A prepaid card stores the negative of its available balance (BalanceService).
                $add('prepaid', $line + ['amount' => Money::negate($outstanding)]);
            } elseif (Money::compare($outstanding, '0') < 0) {
                $add('card_credit', $line + ['amount' => Money::negate($outstanding)]);
            } elseif (Money::compare($outstanding, '0') > 0) {
                $add('card_outstanding', $line + ['amount' => $outstanding]);
            }
        }

        $loans = Loan::query()->ownedBy($user)->whereNotIn('status', ['settled', 'written_off'])->with('contact:id,name')->orderBy('occurred_at')->get();
        foreach ($loans as $loan) {
            $principal = LoanLedger::figures($loan)['outstanding_principal'];
            if (Money::compare($principal, '0') > 0) {
                $add($loan->direction === 'lent' ? 'receivables' : 'payables', [
                    'type' => 'loan', 'id' => (string) $loan->id, 'name' => ($loan->direction === 'lent' ? 'Lent to ' : 'Borrowed from ').($loan->contact?->name ?? 'contact'),
                    'reference' => $loan->reference, 'route' => 'workspace.loans.show', 'amount' => $principal, 'note' => null,
                ]);
            }
        }

        $emis = DB::table('emis')->where('user_id', $userId)->whereNull('deleted_at')->where('source', '<>', 'card_emi')
            ->whereIn('status', ['active'])->where('outstanding_principal', '>', 0)->orderBy('name')->get(['id', 'reference', 'name', 'outstanding_principal']);
        foreach ($emis as $e) {
            $add('emi', ['type' => 'emi', 'id' => $e->id, 'name' => $e->name, 'reference' => $e->reference, 'route' => 'workspace.emi.show', 'amount' => Money::normalize((string) $e->outstanding_principal), 'note' => null]);
        }

        return $this->totals($groups, $excluded);
    }

    /**
     * Net worth as it stood at the end of a local date (the annual review's year start and end). The same rules
     * as for(), worked out from the transactions up to that moment: balances through BalanceService's formula
     * with an end time; loans and EMI plans from the principal they had then less the principal parts paid by
     * then. Records not yet opened (or whose principal had not arrived) do not count; a loan written off by then
     * counts as zero. Records in the Recycle Bin never count.
     *
     * @return array{assets: string, liabilities: string, net_worth: string, groups: array<string, array<string, mixed>>, excluded: list<array<string, mixed>>}
     */
    public function at(User $user, string $localDate): array
    {
        $userId = (string) $user->getKey();
        $until = UserTime::localDayStartUtc((new DateTimeImmutable($localDate))->modify('+1 day')->format('Y-m-d'), Clock::timezone($userId))->format('Y-m-d H:i:s');
        $balances = app(BalanceService::class);
        $groups = [];
        foreach (self::GROUPS as $key => [$label, $side]) {
            $groups[$key] = ['label' => $label, 'side' => $side, 'total' => '0.00', 'lines' => []];
        }
        $excluded = [];
        $add = function (string $group, array $line) use (&$groups): void {
            $groups[$group]['lines'][] = $line;
            $groups[$group]['total'] = Money::add($groups[$group]['total'], $line['amount']);
        };

        $accounts = DB::table('accounts')->where('user_id', $userId)->whereNull('deleted_at')->where('opening_balance_date', '<=', $localDate)->orderBy('name')
            ->get(['id', 'reference', 'name', 'account_type', 'include_in_net_worth']);
        foreach ($accounts as $a) {
            $line = ['type' => 'account', 'id' => $a->id, 'name' => $a->name, 'reference' => $a->reference, 'route' => 'workspace.accounts.show', 'amount' => Money::normalize((string) $balances->expectedAccountBalance($a->id, $until)), 'note' => null];
            if (! $a->include_in_net_worth) {
                $excluded[] = $line;

                continue;
            }
            $add($a->account_type === 'cash' ? 'cash' : 'bank', $line);
        }

        $cards = DB::table('cards')->where('user_id', $userId)->whereNull('deleted_at')->whereIn('card_type', ['credit', 'prepaid'])
            // A card counts from its opening date, or from when it was added if it has none.
            ->where(fn ($q) => $q->where('opening_outstanding_date', '<=', $localDate)->orWhere(fn ($w) => $w->whereNull('opening_outstanding_date')->where('created_at', '<', $until)))
            ->orderBy('name')->get(['id', 'reference', 'name', 'card_type']);
        foreach ($cards as $c) {
            $outstanding = Money::normalize((string) $balances->expectedCardOutstanding($c->id, $until));
            $line = ['type' => 'card', 'id' => $c->id, 'name' => $c->name, 'reference' => $c->reference, 'route' => 'workspace.cards.show', 'note' => null];
            if ($c->card_type === 'prepaid') {
                $add('prepaid', $line + ['amount' => Money::negate($outstanding)]);
            } elseif (Money::compare($outstanding, '0') < 0) {
                $add('card_credit', $line + ['amount' => Money::negate($outstanding)]);
            } elseif (Money::compare($outstanding, '0') > 0) {
                $add('card_outstanding', $line + ['amount' => $outstanding]);
            }
        }

        $paidBy = fn (string $column, array $ids) => $ids === [] ? collect() : ObligationLinks::live($userId)->where('t.occurred_at', '<', $until)
            ->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES)->whereIn('op.'.$column, $ids)->groupBy('op.'.$column)
            ->selectRaw('op.'.$column.' AS id, SUM(op.principal_part) AS paid')->pluck('paid', 'id');

        $loans = DB::table('loans as l')->join('contacts as c', 'c.id', '=', 'l.contact_id')->where('l.user_id', $userId)->whereNull('l.deleted_at')
            ->where('l.occurred_at', '<', $until)->get(['l.id', 'l.reference', 'l.direction', 'l.principal', 'c.name']);
        $loanPaid = $paidBy('loan_id', $loans->pluck('id')->all());
        $writtenOff = $loans->isEmpty() ? collect() : DB::table('transactions')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'completed')
            ->whereIn('write_off_loan_id', $loans->pluck('id'))->where('occurred_at', '<', $until)->pluck('write_off_loan_id')->flip();
        foreach ($loans as $loan) {
            $principal = Money::subtract((string) $loan->principal, Money::normalize((string) ($loanPaid[$loan->id] ?? '0')));
            if (! isset($writtenOff[$loan->id]) && Money::compare($principal, '0') > 0) {
                $add($loan->direction === 'lent' ? 'receivables' : 'payables', [
                    'type' => 'loan', 'id' => $loan->id, 'name' => ($loan->direction === 'lent' ? 'Lent to ' : 'Borrowed from ').$loan->name, 'reference' => $loan->reference,
                    'route' => 'workspace.loans.show', 'amount' => $principal, 'note' => null,
                ]);
            }
        }

        $emis = DB::table('emis')->where('user_id', $userId)->whereNull('deleted_at')->where('source', '<>', 'card_emi')->get(['id', 'reference', 'name', 'principal', 'disbursement_mode']);
        if ($emis->isNotEmpty()) {
            $ids = $emis->pluck('id')->all();
            $disbursed = ObligationLinks::live($userId)->where('t.occurred_at', '<', $until)->where('op.purpose', 'disbursement')->whereIn('op.emi_id', $ids)->pluck('op.emi_id')->flip();
            $funded = DB::table('transactions')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'completed')->whereIn('funding_emi_id', $ids)
                ->where('occurred_at', '<', $until)->groupBy('funding_emi_id')->selectRaw('funding_emi_id AS id, SUM(amount) AS total')->pluck('total', 'id');
            $installments = DB::table('emi_installments')->whereIn('emi_id', $ids)->pluck('emi_id', 'id');
            $byPlan = $paidBy('emi_id', $ids)->all();
            foreach ($paidBy('emi_installment_id', $installments->keys()->all()) as $installmentId => $paid) {
                $plan = $installments[$installmentId];
                $byPlan[$plan] = Money::add(Money::normalize((string) ($byPlan[$plan] ?? '0')), Money::normalize((string) $paid));
            }
            foreach ($emis as $e) {
                // EmiLedger::principalArrived, as of the date: the disbursement, or purchases adding up to the principal.
                $arrived = $e->disbursement_mode === 'to_account' ? isset($disbursed[$e->id])
                    : Money::compare(Money::normalize((string) ($funded[$e->id] ?? '0')), (string) $e->principal) === 0;
                $principal = Money::subtract((string) $e->principal, Money::normalize((string) ($byPlan[$e->id] ?? '0')));
                if ($arrived && Money::compare($principal, '0') > 0) {
                    $add('emi', ['type' => 'emi', 'id' => $e->id, 'name' => $e->name, 'reference' => $e->reference, 'route' => 'workspace.emi.show', 'amount' => $principal, 'note' => null]);
                }
            }
        }

        return $this->totals($groups, $excluded);
    }

    /** @return array{assets: string, liabilities: string, net_worth: string, groups: array<string, array<string, mixed>>, excluded: list<array<string, mixed>>} */
    private function totals(array $groups, array $excluded): array
    {
        $assets = '0.00';
        $liabilities = '0.00';
        foreach ($groups as $group) {
            if ($group['side'] === 'asset') {
                $assets = Money::add($assets, $group['total']);
            } else {
                $liabilities = Money::add($liabilities, $group['total']);
            }
        }

        return ['assets' => $assets, 'liabilities' => $liabilities, 'net_worth' => Money::subtract($assets, $liabilities), 'groups' => $groups, 'excluded' => $excluded];
    }
}
