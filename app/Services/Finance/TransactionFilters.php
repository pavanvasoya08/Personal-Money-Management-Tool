<?php

namespace App\Services\Finance;

use App\Models\Category;
use App\Models\User;
use App\Services\Obligations\Clock;
use App\Support\MoneyInput;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The transaction list filters, shared by the Transactions screen and its direct export (Phase 15), so the
 * file holds exactly the rows the screen lists. Every value is checked against a pattern or a fixed list; ids
 * only ever match inside the owner's own query.
 */
final class TransactionFilters
{
    public const KEYS = ['q', 'type', 'status', 'holding', 'category', 'tag', 'contact', 'method', 'from', 'to', 'min', 'max'];

    /** @param  array<string, mixed>  $input @return array<string, ?string> */
    public static function normalise(array $input): array
    {
        $date = fn (string $key) => is_string($input[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key]) === 1 ? $input[$key] : null;
        $amount = fn (string $key) => ($v = MoneyInput::clean($input[$key] ?? null)) !== null && preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v) === 1 ? $v : null;
        $id = fn (string $key) => is_string($input[$key] ?? null) && preg_match('/^[0-9A-Za-z]{26}$/', $input[$key]) === 1 ? $input[$key] : null;

        return [
            'q' => is_string($input['q'] ?? null) && trim($input['q']) !== '' ? mb_substr(trim($input['q']), 0, 100) : null,
            'type' => in_array($input['type'] ?? null, TransactionTypeRules::LIST_TYPES, true) ? $input['type'] : null,
            'status' => array_key_exists((string) ($input['status'] ?? ''), TransactionTypeRules::STATUSES) ? $input['status'] : null,
            'holding' => is_string($input['holding'] ?? null) && preg_match('/^(account|card):[0-9A-Za-z]{26}$/', $input['holding']) === 1 ? $input['holding'] : null,
            'category' => $id('category'),
            // MIS-001: a tag by its name (case ignored), as tags are shown and typed by name.
            'tag' => is_string($input['tag'] ?? null) && trim($input['tag']) !== '' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $input['tag']) ?? ''), 0, 60) : null,
            'contact' => $id('contact'),
            'method' => $id('method'),
            'from' => $date('from'),
            'to' => $date('to'),
            'min' => $amount('min'),
            'max' => $amount('max'),
        ];
    }

    /** @param  array<string, ?string>  $filters */
    public static function apply(User $user, Builder $query, array $filters): Builder
    {
        $tz = Clock::timezone((string) $user->getKey());
        $like = fn (string $term) => '%'.addcslashes($term, '\\%_').'%';

        return $query
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('reference', 'like', $like($term))->orWhere('description', 'like', $like($term))->orWhere('notes', 'like', $like($term))))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['holding'] ?? null, function ($q, $holding): void {
                [$kind, $holdingId] = explode(':', $holding, 2);
                $kind === 'account'
                    ? $q->where(fn ($w) => $w->where('source_account_id', $holdingId)->orWhere('destination_account_id', $holdingId))
                    : $q->where(fn ($w) => $w->where('source_card_id', $holdingId)->orWhere('destination_card_id', $holdingId)->orWhere('debit_card_id', $holdingId));
            })
            // A main category also matches its subcategories, and a split matches through its parts.
            ->when($filters['category'] ?? null, function ($q, $category) use ($user): void {
                $ids = Category::withTrashed()->ownedBy($user)->where('parent_id', $category)->pluck('id')->push($category)->all();
                $q->where(fn ($w) => $w->whereIn('category_id', $ids)
                    ->orWhereIn('id', DB::table('transaction_splits')->where('user_id', $user->getKey())->whereIn('category_id', $ids)->select('transaction_id')));
            })
            ->when($filters['tag'] ?? null, fn ($q, $tag) => $q->whereIn('id', DB::table('taggables as tg')->join('tags', 'tags.id', '=', 'tg.tag_id')
                ->where('tg.user_id', $user->getKey())->where('tags.user_id', $user->getKey())->where('tg.taggable_type', 'transaction')
                ->whereNull('tags.deleted_at')->whereRaw('LOWER(tags.name) = ?', [mb_strtolower($tag)])->select('tg.taggable_id')))
            ->when($filters['contact'] ?? null, fn ($q, $contact) => $q->where('contact_id', $contact))
            ->when($filters['method'] ?? null, fn ($q, $method) => $q->where('payment_method_id', $method))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('occurred_at', '>=', UserTime::localDayStartUtc($from, $tz)->format('Y-m-d H:i:s')))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('occurred_at', '<', UserTime::localDayStartUtc((new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s')))
            ->when($filters['min'] ?? null, fn ($q, $min) => $q->where('amount', '>=', $min))
            ->when($filters['max'] ?? null, fn ($q, $max) => $q->where('amount', '<=', $max));
    }
}
