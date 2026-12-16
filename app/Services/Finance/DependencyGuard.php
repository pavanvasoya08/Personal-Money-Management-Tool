<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/**
 * Which records still use a bank institution, account, card, category, contact or transaction (every foreign
 * key to them is RESTRICT). Soft delete is blocked while a non-deleted record uses the target (Matrix
 * footnote 1: close or archive instead); permanent delete is blocked while any record, deleted or not, still
 * uses it, because the database would refuse it. Counts only the owner's rows; never another user's.
 *
 * The list covers the approved schema, so tables that later phases fill (EMI, subscriptions, budgets…) are
 * already checked.
 */
final class DependencyGuard
{
    /** target table => list of [using table, column, label (plural, for messages)] */
    private const USES = [
        'bank_institutions' => [
            ['accounts', 'bank_institution_id', 'bank accounts'],
            ['cards', 'issuer_bank_institution_id', 'cards'],
        ],
        'accounts' => [
            ['transactions', 'source_account_id', 'transactions'],
            ['transactions', 'destination_account_id', 'transactions'],
            ['cards', 'linked_account_id', 'debit cards'],
            ['emis', 'payment_account_id', 'EMIs'],
            ['goals', 'linked_account_id', 'goals'],
            ['reconciliations', 'account_id', 'reconciliations'],
            ['recurring_rules', 'source_account_id', 'recurring rules'],
            ['recurring_rules', 'destination_account_id', 'recurring rules'],
            ['subscriptions', 'payment_account_id', 'subscriptions'],
        ],
        'cards' => [
            ['transactions', 'source_card_id', 'transactions'],
            ['transactions', 'debit_card_id', 'transactions'],
            ['transactions', 'destination_card_id', 'transactions'],
            ['emis', 'card_id', 'EMIs'],
            ['reconciliations', 'card_id', 'reconciliations'],
            ['recurring_rules', 'source_card_id', 'recurring rules'],
            ['recurring_rules', 'destination_card_id', 'recurring rules'],
            ['subscriptions', 'payment_card_id', 'subscriptions'],
        ],
        'categories' => [
            ['transactions', 'category_id', 'transactions'],
            ['transaction_splits', 'category_id', 'transaction splits'],
            ['categories', 'parent_id', 'subcategories'],
            ['budget_lines', 'category_id', 'budget lines'],
            ['recurring_rules', 'category_id', 'recurring rules'],
            ['subscriptions', 'category_id', 'subscriptions'],
        ],
        'contacts' => [
            ['transactions', 'contact_id', 'transactions'],
            ['loans', 'contact_id', 'loans'],
            ['emis', 'lender_contact_id', 'EMIs'],
            ['recurring_rules', 'contact_id', 'recurring rules'],
            ['subscriptions', 'contact_id', 'subscriptions'],
        ],
        'note_categories' => [
            ['notes', 'note_category_id', 'notes'],
        ],
        'transactions' => [
            ['transactions', 'refund_of_transaction_id', 'refunds'],
            ['transaction_splits', 'transaction_id', 'split parts'],
            ['obligation_payments', 'transaction_id', 'obligation payments'],
            ['goal_contributions', 'transaction_id', 'goal contributions'],
            ['reconciliation_items', 'transaction_id', 'reconciliation items'],
        ],
    ];

    /**
     * Uses by label, e.g. ['transactions' => 12, 'debit cards' => 1]. Only labels with at least one use.
     *
     * @return array<string, int>
     */
    /** @param  list<string>  $ignoreTables  using tables that do not block this check */
    public function uses(string $table, string $ownerId, string $id, bool $includeDeleted = false, array $ignoreTables = []): array
    {
        $found = [];
        foreach (self::USES[$table] ?? [] as [$using, $column, $label]) {
            if (in_array($using, $ignoreTables, true)) {
                continue;
            }
            $count = DB::table($using)->where('user_id', $ownerId)->where($column, $id)
                ->when(! $includeDeleted, fn ($q) => $q->whereNull('deleted_at'))
                ->count();
            if ($count > 0) {
                $found[$label] = ($found[$label] ?? 0) + $count;
            }
        }

        return $found;
    }

    /** "12 transactions and 1 debit card" style text for messages. */
    public static function describe(array $uses): string
    {
        $parts = [];
        foreach ($uses as $label => $count) {
            $parts[] = $count.' '.($count === 1 ? self::singular($label) : $label);
        }

        return count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)).' and '.end($parts) : ($parts[0] ?? '');
    }

    private static function singular(string $label): string
    {
        return match ($label) {
            'subcategories' => 'subcategory',
            'EMIs' => 'EMI',
            'split parts' => 'split part',
            default => rtrim($label, 's'),
        };
    }
}
