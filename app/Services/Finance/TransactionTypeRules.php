<?php

namespace App\Services\Finance;

/** The transaction types and statuses Phase 6 creates (income, expense, transfer). Others come with their modules. */
final class TransactionTypeRules
{
    public const PHASE_TYPES = ['income', 'expense', 'transfer'];

    public const STATUSES = ['completed' => 'Completed — affects balances', 'pending' => 'Pending — not counted yet'];

    public static function categoryKind(string $type): ?string
    {
        return match ($type) {
            'income' => 'income',
            'expense' => 'expense',
            default => null,
        };
    }
}
