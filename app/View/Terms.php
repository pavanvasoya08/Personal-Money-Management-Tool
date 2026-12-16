<?php

namespace App\View;

/**
 * Short plain-English meanings of the money words used on screens (UX-013), shown by <x-term>. The same words
 * as the "Glossary of terms" guide; the financial term itself is never replaced.
 */
final class Terms
{
    public const MEANINGS = [
        'opening_balance' => 'What the account held on the day you started tracking it.',
        'current_balance' => 'Opening balance plus completed money in, minus completed money out.',
        'outstanding' => 'What you owe on this credit card right now.',
        'available_credit' => 'Credit limit minus outstanding: how much more you can spend on the card.',
        'credit_used' => 'Outstanding as a share of the credit limit.',
        'pending' => 'Not counted yet: a pending entry changes no balance or total until you mark it completed.',
        'receivable' => 'Money others owe you (money you lent), principal still to come back.',
        'payable' => 'Money you owe others (money you borrowed), principal still to repay.',
        'principal' => 'The amount lent or borrowed, without interest.',
        'net_worth' => 'What you own minus what you owe, using only the accounts, cards and loans you track here.',
        'live_data' => 'Figures worked out now from your current records.',
        'frozen_snapshot' => 'This month’s figures saved as they were, so later edits do not change them.',
        'budget_used' => 'Spending so far as a share of the budget limit.',
        'write_off' => 'You stopped expecting money you lent to come back.',
        'reconciliation' => 'Checking your entries against a bank or card statement.',
        'transfer' => 'Money moved between your own accounts or cards. Never income or expense.',
    ];

    public static function meaning(string $term): string
    {
        return self::MEANINGS[$term] ?? '';
    }
}
