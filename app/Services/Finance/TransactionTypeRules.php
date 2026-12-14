<?php

namespace App\Services\Finance;

use App\Enums\TransactionType;

/**
 * The transaction types and statuses entered on the Transactions screens. Income, expense and transfer are
 * created from the form; a refund is created from the expense it refunds (Phase 7). The obligation types
 * arrive with their Phase 9 modules. Only completed entries count in balances and totals (MRD Part 9 statuses).
 */
final class TransactionTypeRules
{
    /** Types the Add transaction form offers. */
    public const PHASE_TYPES = ['income', 'expense', 'transfer'];

    /** Types the list can show and filter by. */
    public const LIST_TYPES = ['income', 'expense', 'transfer', 'refund', 'obligation_out', 'obligation_in'];

    public const STATUSES = [
        'completed' => 'Completed — affects balances',
        'pending' => 'Pending — not counted yet',
        'failed' => 'Failed — never counted',
        'cancelled' => 'Cancelled — never counted',
    ];

    /** Types whose amount may be shared across categories (Schema: split rows have the parent's kind). */
    public const SPLITTABLE = ['income', 'expense'];

    /** Statuses a duplicate warning compares against (Financial Calculation Rules: completed or pending). */
    public const DUPLICATE_STATUSES = ['completed', 'pending'];

    /** A refund points to an expense with one of these statuses; failed and cancelled refunds never count. */
    public const REFUND_COUNTING_STATUSES = ['completed', 'pending'];

    public static function label(string $type): string
    {
        return TransactionType::from($type)->label();
    }

    public static function categoryKind(string $type): ?string
    {
        return match ($type) {
            'income' => 'income',
            'expense', 'refund' => 'expense',
            default => null,
        };
    }
}
