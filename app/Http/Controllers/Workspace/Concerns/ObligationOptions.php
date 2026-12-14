<?php

namespace App\Http\Controllers\Workspace\Concerns;

use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Finance\PossibleDuplicate;
use App\Services\Obligations\Clock;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Select options and the duplicate warning shared by the Phase 9 screens. Only the user's own records appear. */
trait ObligationOptions
{
    /** @return array<string, string> "account:<id>" => label */
    protected function accountOptions(User $user, array $keep = []): array
    {
        return Account::query()->ownedBy($user)->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', array_filter($keep)))
            ->orderByRaw("FIELD(account_type, 'bank', 'cash')")->orderBy('name')->get()
            ->mapWithKeys(fn (Account $a) => ['account:'.$a->id => $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '')])->all();
    }

    /** Accounts and cards, grouped. @return array<string, array<string, string>> */
    protected function holdingOptions(User $user, bool $cards = true, array $keep = [], array $cardTypes = ['credit', 'debit', 'prepaid']): array
    {
        $groups = ['Accounts' => $this->accountOptions($user, $keep)];
        if ($cards) {
            $groups['Cards'] = Card::query()->ownedBy($user)->whereIn('card_type', $cardTypes)
                ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', array_filter($keep)))
                ->orderByRaw("FIELD(card_type, 'credit', 'debit', 'prepaid')")->orderBy('name')->get()
                ->mapWithKeys(fn (Card $c) => ['card:'.$c->id => $c->name.($c->card_last4 ? ' ••'.$c->card_last4 : '').' · '.ucfirst($c->card_type)])->all();
        }

        return $groups;
    }

    /** @return array<string, string> */
    protected function creditCardOptions(User $user, ?string $keep = null): array
    {
        return Card::query()->ownedBy($user)->where('card_type', 'credit')->where(fn ($q) => $q->where('status', 'active')->when($keep, fn ($w, $k) => $w->orWhere('id', $k)))
            ->orderBy('name')->get()->mapWithKeys(fn (Card $c) => [$c->id => $c->name.($c->card_last4 ? ' ••'.$c->card_last4 : '')])->all();
    }

    /** Categories of one kind, main categories followed by their subcategories. @return array<string, string> */
    protected function categoryOptionsOf(User $user, string $kind, ?string $keep = null): array
    {
        $all = Category::query()->ownedBy($user)->where('kind', $kind)
            ->where(fn ($q) => $q->where('is_archived', false)->when($keep, fn ($w, $k) => $w->orWhere('id', $k)))
            ->orderBy('sort_order')->orderBy('name')->get();
        $options = [];
        foreach ($all->whereNull('parent_id') as $parent) {
            $options[$parent->id] = $parent->name;
            foreach ($all->where('parent_id', $parent->id) as $child) {
                $options[$child->id] = '— '.$child->name;
            }
        }
        foreach ($all->whereNotNull('parent_id')->whereNotIn('parent_id', $all->whereNull('parent_id')->modelKeys()) as $orphan) {
            $options[$orphan->id] = $orphan->name;
        }

        return $options;
    }

    /** @return array<string, string> */
    protected function contactOptions(User $user, ?string $keep = null): array
    {
        return Contact::withTrashed()->ownedBy($user)->where(fn ($q) => $q->whereNull('deleted_at')->when($keep, fn ($w, $k) => $w->orWhere('id', $k)))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, string> */
    protected function paymentMethodOptions(?string $keep = null): array
    {
        return PaymentMethod::query()->where(fn ($q) => $q->where('is_active', true)->when($keep, fn ($w, $k) => $w->orWhere('id', $k)))
            ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all();
    }

    protected function nowInput(User $user): string
    {
        return Clock::nowInput((string) $user->getKey());
    }

    /** Like attempt(), plus the duplicate warning: nothing is saved and the form offers "save anyway". */
    protected function attemptWithDuplicates(Closure $work, Closure $onSuccess): RedirectResponse
    {
        try {
            return $this->attempt($work, $onSuccess);
        } catch (PossibleDuplicate $e) {
            return back()->withInput()->with('duplicates', $e->matches);
        }
    }
}
