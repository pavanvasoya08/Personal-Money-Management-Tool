<?php

namespace App\Enums;

/** Only completed transactions affect balances and reports (Schema Document, transactions.status). */
enum TransactionStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Pending => 'warning',
            self::Failed => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}
