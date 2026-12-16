<?php

namespace App\Services\Reporting;

use App\Models\Loan;
use App\Models\User;
use App\Services\Obligations\LoanLedger;
use App\Support\Money;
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
            ->get(['reference', 'name', 'account_type', 'current_balance', 'status', 'include_in_net_worth']);
        foreach ($accounts as $a) {
            $line = ['name' => $a->name, 'reference' => $a->reference, 'route' => 'workspace.accounts.show', 'amount' => Money::normalize((string) $a->current_balance), 'note' => $a->status === 'closed' ? 'Closed' : null];
            if (! $a->include_in_net_worth) {
                $excluded[] = $line;

                continue;
            }
            $add($a->account_type === 'cash' ? 'cash' : 'bank', $line);
        }

        $cards = DB::table('cards')->where('user_id', $userId)->whereNull('deleted_at')->whereIn('card_type', ['credit', 'prepaid'])->orderBy('name')
            ->get(['reference', 'name', 'card_type', 'current_outstanding', 'status']);
        foreach ($cards as $c) {
            $outstanding = Money::normalize((string) $c->current_outstanding);
            $line = ['name' => $c->name, 'reference' => $c->reference, 'route' => 'workspace.cards.show', 'note' => $c->status === 'closed' ? 'Closed' : null];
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
                    'name' => ($loan->direction === 'lent' ? 'Lent to ' : 'Borrowed from ').($loan->contact?->name ?? 'contact'),
                    'reference' => $loan->reference, 'route' => 'workspace.loans.show', 'amount' => $principal, 'note' => null,
                ]);
            }
        }

        $emis = DB::table('emis')->where('user_id', $userId)->whereNull('deleted_at')->where('source', '<>', 'card_emi')
            ->whereIn('status', ['active'])->where('outstanding_principal', '>', 0)->orderBy('name')->get(['reference', 'name', 'outstanding_principal']);
        foreach ($emis as $e) {
            $add('emi', ['name' => $e->name, 'reference' => $e->reference, 'route' => 'workspace.emi.show', 'amount' => Money::normalize((string) $e->outstanding_principal), 'note' => null]);
        }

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
