<?php

namespace Tests\Concerns;

use App\Models\Account;
use App\Models\BankInstitution;
use App\Models\Card;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\AccountManager;
use App\Services\Finance\BankInstitutionManager;
use App\Services\Finance\CardManager;
use App\Services\Finance\TransactionManager;
use Illuminate\Support\Facades\DB;

/**
 * Phase 6 fixtures built through the real services (fictional names and amounts only). Fixture users are in
 * Asia/Kolkata (UTC+05:30).
 */
trait FinanceFixtures
{
    protected function bank(User $owner, string $name = 'Fixture Bank'): BankInstitution
    {
        return app(BankInstitutionManager::class)->create($owner, ['name' => $name]);
    }

    protected function bankAccount(User $owner, string $opening = '10000.00', string $date = '2026-04-01', ?BankInstitution $bank = null, string $name = 'Fixture Savings'): Account
    {
        $bank ??= BankInstitution::query()->ownedBy($owner)->first() ?? $this->bank($owner);

        return app(AccountManager::class)->create($owner, [
            'account_type' => 'bank', 'name' => $name, 'bank_institution_id' => $bank->id, 'bank_account_subtype' => 'savings',
            'opening_balance' => $opening, 'opening_balance_date' => $date, 'include_in_net_worth' => true,
        ]);
    }

    protected function cash(User $owner, string $opening = '0.00', string $date = '2026-04-01', string $name = 'Fixture Wallet'): Account
    {
        return app(AccountManager::class)->create($owner, [
            'account_type' => 'cash', 'name' => $name, 'opening_balance' => $opening, 'opening_balance_date' => $date, 'include_in_net_worth' => true,
        ]);
    }

    protected function creditCard(User $owner, string $opening = '0.00', string $limit = '50000.00', string $date = '2026-04-01'): Card
    {
        return app(CardManager::class)->create($owner, [
            'card_type' => 'credit', 'name' => 'Fixture Credit', 'credit_limit' => $limit, 'opening_outstanding' => $opening, 'opening_outstanding_date' => $date,
        ]);
    }

    protected function debitCard(User $owner, Account $linked): Card
    {
        return app(CardManager::class)->create($owner, ['card_type' => 'debit', 'name' => 'Fixture Debit', 'linked_account_id' => $linked->id]);
    }

    protected function prepaidCard(User $owner, string $available = '0.00', string $date = '2026-04-01'): Card
    {
        return app(CardManager::class)->create($owner, ['card_type' => 'prepaid', 'name' => 'Fixture Prepaid', 'opening_available' => $available, 'opening_outstanding_date' => $date]);
    }

    protected function category(User $owner, string $kind = 'expense', string $name = 'Fixture Groceries'): Category
    {
        return $this->makeCategory($owner, $name, $kind);
    }

    /** Record a transaction through the service. $holding is an Account or Card (income/expense), or [from, to] for a transfer. */
    protected function record(User $owner, string $type, string $amount, Account|Card|array $holding, ?Category $category = null, string $when = '2026-05-10T10:30', string $status = 'completed'): Transaction
    {
        // Fixtures may repeat an entry on purpose; the duplicate warning has its own tests.
        $data = ['type' => $type, 'status' => $status, 'occurred_at' => $when, 'amount' => $amount, 'confirm_duplicate' => true];
        if ($type === 'transfer') {
            [$from, $to] = $holding;
            $data['from'] = $this->holdingKey($from);
            $data['to'] = $this->holdingKey($to);
        } else {
            $data['holding'] = $this->holdingKey($holding);
            $data['category_id'] = ($category ?? $this->category($owner, $type === 'income' ? 'income' : 'expense', 'Fixture '.ucfirst($type).' '.uniqid()))->id;
        }

        return app(TransactionManager::class)->create($owner, $data);
    }

    /**
     * A split income or expense. $parts is a list of [Category, amount].
     *
     * @param  list<array{0: Category, 1: string}>  $parts
     */
    protected function recordSplit(User $owner, string $type, string $amount, Account|Card $holding, array $parts, string $when = '2026-05-10T10:30'): Transaction
    {
        return app(TransactionManager::class)->create($owner, [
            'type' => $type, 'status' => 'completed', 'occurred_at' => $when, 'amount' => $amount, 'holding' => $this->holdingKey($holding),
            'confirm_duplicate' => true, 'split' => true, 'splits' => array_map(fn ($p) => ['category_id' => $p[0]->id, 'amount' => $p[1], 'note' => null], $parts),
        ]);
    }

    /** A refund of $original into $holding (defaults to where the expense was paid from). */
    protected function refund(User $owner, Transaction $original, string $amount, Account|Card|null $holding = null, string $when = '2026-05-20T10:30', string $status = 'completed'): Transaction
    {
        $holding ??= $original->source_card_id ? Card::query()->findOrFail($original->source_card_id) : Account::query()->findOrFail($original->source_account_id);

        return app(TransactionManager::class)->create($owner, [
            'type' => 'refund', 'refund_of' => $original->reference, 'status' => $status, 'occurred_at' => $when, 'amount' => $amount,
            'holding' => $this->holdingKey($holding), 'confirm_duplicate' => true,
        ]);
    }

    protected function holdingKey(Account|Card $holding): string
    {
        return ($holding instanceof Account ? 'account:' : 'card:').$holding->id;
    }

    protected function balanceOf(Account $account): string
    {
        return (string) DB::table('accounts')->where('id', $account->id)->value('current_balance');
    }

    protected function outstandingOf(Card $card): string
    {
        return (string) DB::table('cards')->where('id', $card->id)->value('current_outstanding');
    }
}
