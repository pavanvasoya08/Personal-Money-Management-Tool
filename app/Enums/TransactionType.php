<?php

namespace App\Enums;

/** Transaction types (Schema Document, transactions.type). All share one TXN- sequence per user (R-1). */
enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Transfer = 'transfer';
    case Refund = 'refund';
    case ObligationOut = 'obligation_out';
    case ObligationIn = 'obligation_in';

    public function label(): string
    {
        return match ($this) {
            self::Income => 'Income',
            self::Expense => 'Expense',
            self::Transfer => 'Transfer',
            self::Refund => 'Refund',
            self::ObligationOut => 'Loan / EMI out',
            self::ObligationIn => 'Loan / EMI in',
        };
    }

    /** Presentation tone used by badges and amounts (design tokens), never a calculation rule. */
    public function tone(): string
    {
        return match ($this) {
            self::Income => 'income',
            self::Expense => 'expense',
            self::Transfer => 'transfer',
            self::Refund => 'refund',
            self::ObligationOut, self::ObligationIn => 'obligation',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Income => 'icon-arrow-down-left',
            self::Expense => 'icon-arrow-up-right',
            self::Transfer => 'icon-arrow-left-right',
            self::Refund => 'icon-rotate-ccw',
            self::ObligationOut => 'icon-external-link',
            self::ObligationIn => 'icon-log-in',
        };
    }
}
