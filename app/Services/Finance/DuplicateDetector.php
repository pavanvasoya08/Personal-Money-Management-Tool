<?php

namespace App\Services\Finance;

use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Possible duplicates of a new transaction (Financial Calculation Rules, Duplicate transaction warning): an
 * existing completed or pending, non-deleted transaction of the same user with the same type, the same amount,
 * the same account or card, occurred_at within 24 hours either side, and either the same payee or payer or none
 * on both. Only the owner's own rows are ever read.
 */
final class DuplicateDetector
{
    /**
     * @param  array<string, mixed>  $attributes  resolved transaction attributes (occurred_at in UTC)
     * @return list<array{reference: string, occurred_at: string, amount: string, description: ?string}>
     */
    public function matches(User $owner, array $attributes, ?string $exceptId = null): array
    {
        $at = new DateTimeImmutable((string) $attributes['occurred_at'], new DateTimeZone('UTC'));

        $query = DB::table('transactions')
            ->where('user_id', $owner->getKey())
            ->whereNull('deleted_at')
            ->whereIn('status', TransactionTypeRules::DUPLICATE_STATUSES)
            ->where('type', $attributes['type'])
            ->where('amount', $attributes['amount'])
            ->whereBetween('occurred_at', [$at->modify('-24 hours')->format('Y-m-d H:i:s'), $at->modify('+24 hours')->format('Y-m-d H:i:s')])
            ->when($exceptId, fn ($q, $id) => $q->where('id', '<>', $id));

        // The same account or card: the one the money leaves or enters (a debit card spend is on its account).
        foreach (['source_account_id', 'source_card_id'] as $column) {
            $value = $attributes[$column] ?? null;
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        $contact = $attributes['contact_id'] ?? null;
        $contact === null ? $query->whereNull('contact_id') : $query->where('contact_id', $contact);

        return $query->orderBy('occurred_at')->limit(5)->get(['reference', 'occurred_at', 'amount', 'description'])
            ->map(fn ($row) => [
                'reference' => (string) $row->reference,
                'occurred_at' => (string) $row->occurred_at,
                'amount' => (string) $row->amount,
                'description' => $row->description,
            ])->all();
    }
}
