<?php

namespace App\Services\Reporting;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Smart reports (MRD module 17): income, net expense and savings for any supported period, with the income and
 * expense groups of one dimension (Breakdown), plus the statement — the period's transactions in date order.
 * Totals come from PeriodTotals, so a report always matches the dashboard, the calendar and the transaction
 * summary for the same dates. Only the owner's records are read.
 */
final class SmartReport
{
    public const KINDS = ['summary' => 'Summary', 'statement' => 'Statement'];

    /** Statuses listed on a statement; failed and cancelled entries never count and are left out. */
    public const STATEMENT_STATUSES = ['completed', 'pending'];

    public function __construct(private readonly PeriodTotals $totals, private readonly Breakdown $breakdown) {}

    /** @return array<string, mixed> */
    public function summary(User $user, ReportPeriod $period, string $dimension): array
    {
        $p = $period->period;

        return [
            'totals' => $this->totals->forPeriod($user, $p->start, $p->end),
            'dimension' => array_key_exists($dimension, Breakdown::DIMENSIONS) ? $dimension : 'category',
            'income' => $this->breakdown->for($user, 'income', $dimension, $p->start, $p->end),
            'expense' => $this->breakdown->for($user, 'expense', $dimension, $p->start, $p->end),
        ];
    }

    /** The period's completed and pending transactions, oldest first, with what the statement shows. */
    public function statementQuery(User $user, ReportPeriod $period): Builder
    {
        $userId = (string) $user->getKey();
        $tz = Clock::timezone($userId);
        $from = UserTime::localDayStartUtc($period->period->start, $tz)->format('Y-m-d H:i:s');
        $to = UserTime::localDayStartUtc((new DateTimeImmutable($period->period->end))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');

        return Transaction::query()->ownedBy($user)->whereIn('status', self::STATEMENT_STATUSES)
            ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)
            ->with(['category.parent', 'paymentMethod', 'splits.category',
                'contact' => fn ($q) => $q->withTrashed(), 'sourceAccount' => fn ($q) => $q->withTrashed(), 'destinationAccount' => fn ($q) => $q->withTrashed(),
                'sourceCard' => fn ($q) => $q->withTrashed(), 'destinationCard' => fn ($q) => $q->withTrashed()])
            ->orderBy('occurred_at')->orderBy('created_at')->orderBy('id');
    }

    /** One statement line as plain values (screen and exports). @return array<string, mixed> */
    public static function statementLine(Transaction $t, string $timezone): array
    {
        $category = match (true) {
            (bool) $t->is_split => 'Split: '.$t->splits->map(fn ($s) => $s->category?->name)->filter()->unique()->join(', '),
            $t->category !== null => ($t->category->parent ? $t->category->parent->name.' › ' : '').$t->category->name,
            default => '',
        };
        $from = $t->sourceAccount?->name ?? $t->sourceCard?->name ?? '';
        $to = $t->destinationAccount?->name ?? $t->destinationCard?->name ?? '';

        return [
            'date' => UserTime::toLocal($t->occurred_at, $timezone)->format('Y-m-d H:i'),
            'reference' => $t->reference,
            'description' => (string) ($t->description ?? ''),
            'type' => $t->type->label(),
            'type_value' => $t->type->value,
            'category' => $category,
            'holding' => $to !== '' ? trim($from.' → '.$to) : $from,
            'contact' => (string) ($t->contact?->name ?? ''),
            'method' => (string) ($t->paymentMethod?->name ?? ''),
            'status' => ucfirst($t->status->value),
            'amount' => (string) $t->amount,
        ];
    }
}
