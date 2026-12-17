<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Account;
use App\Models\BankInstitution;
use App\Models\Card;
use App\Models\Transaction;
use App\Services\Finance\CardManager;
use App\Services\Obligations\Clock;
use App\Support\Money;
use App\Support\MoneyInput;
use App\View\CardDue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Credit, debit and prepaid cards (CRD), basic records; permission cards.*. */
class CardsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $bin = $this->inBin($request);
        $cards = ($bin ? Card::onlyTrashed() : Card::query())->ownedBy($request->user())->with(['issuerBankInstitution', 'linkedAccount'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))->orWhere('card_last4', (string) $request->query('q'))))
            ->when(array_key_exists((string) $request->query('type'), CardManager::TYPES), fn ($q) => $q->where('card_type', $request->query('type')))
            ->when(array_key_exists((string) $request->query('status'), CardManager::STATUSES), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByRaw("FIELD(card_type, 'credit', 'prepaid', 'debit')")->orderBy('name')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();

        // The figures above the list (design canvas): active credit cards only, worked out on the server.
        $credit = Card::query()->ownedBy($request->user())->where('card_type', 'credit')->where('status', 'active')
            ->get(['current_outstanding', 'credit_limit', 'payment_due_day', 'name', 'user_id']);
        $today = Clock::today((string) $request->user()->getKey());
        $next = $credit->map(fn (Card $c) => ['card' => $c->name, 'due' => CardDue::next($c->payment_due_day, $today)])
            ->filter(fn ($row) => $row['due'] !== null)->sortBy(fn ($row) => $row['due']['date'])->first();
        $owed = $credit->reduce(fn (string $sum, Card $c) => Money::add($sum, (string) $c->current_outstanding), '0.00');
        $limit = $credit->whereNotNull('credit_limit')->reduce(fn (string $sum, Card $c) => Money::add($sum, (string) $c->credit_limit), '0.00');
        $available = $credit->whereNotNull('credit_limit')->reduce(fn (string $sum, Card $c) => Money::add($sum, Money::subtract((string) $c->credit_limit, (string) $c->current_outstanding)), '0.00');

        return view('workspace.cards.index', ['cards' => $cards, 'bin' => $bin, 'today' => $today, 'figures' => [
            'count' => $credit->count(), 'owed' => $owed, 'limit' => $limit, 'available' => $available, 'next' => $next,
        ]]);
    }

    public function show(Request $request, string $reference): View
    {
        $card = $this->owned($request, Card::class, $reference);
        $card->load(['issuerBankInstitution', 'linkedAccount']);
        $recent = Transaction::query()->ownedBy($request->user())
            ->where(fn ($q) => $q->where('source_card_id', $card->getKey())->orWhere('destination_card_id', $card->getKey())->orWhere('debit_card_id', $card->getKey()))
            ->with(TransactionsController::relations())
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(10)->get();

        return view('workspace.cards.show', ['card' => $card, 'recent' => $recent]);
    }

    public function create(Request $request): View
    {
        $type = array_key_exists((string) $request->query('type'), CardManager::TYPES) ? (string) $request->query('type') : 'credit';

        return view('workspace.cards.form', ['card' => null, 'type' => $type] + $this->options($request));
    }

    public function store(Request $request, CardManager $cards): RedirectResponse
    {
        $this->cleanAmounts($request, ['credit_limit', 'opening_outstanding', 'opening_available']);
        $data = $request->validate($this->rules(true), $this->messages());

        return $this->attempt(fn () => $cards->create($request->user(), $data),
            fn (Card $card) => $this->done('workspace.cards.show', $card->reference, 'Card added', $card->name.' ('.$card->reference.') was added.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $card = $this->owned($request, Card::class, $reference, 'update');

        return view('workspace.cards.form', ['card' => $card, 'type' => $card->card_type] + $this->options($request));
    }

    public function update(Request $request, CardManager $cards, string $reference): RedirectResponse
    {
        $card = $this->owned($request, Card::class, $reference, 'update');
        $this->cleanAmounts($request, ['credit_limit', 'opening_outstanding', 'opening_available']);
        $request->merge(['card_type' => $card->card_type]);
        $data = $request->validate($this->rules(false), $this->messages());

        return $this->attempt(fn () => $cards->update($request->user(), $card, $data),
            fn (Card $card) => $this->done('workspace.cards.show', $card->reference, 'Card updated'));
    }

    public function destroy(Request $request, CardManager $cards, string $reference): RedirectResponse
    {
        $card = $this->owned($request, Card::class, $reference, 'delete');

        return $this->attempt(fn () => $cards->delete($request->user(), $card),
            fn () => $this->done('workspace.cards.index', [], 'Moved to the Recycle Bin', $card->name.' can be restored from the Recycle Bin view.'));
    }

    public function restore(Request $request, CardManager $cards, string $reference): RedirectResponse
    {
        $card = $this->owned($request, Card::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $cards->restore($request->user(), $card),
            fn () => $this->done('workspace.cards.show', $card->reference, 'Card restored'));
    }

    public function forceDelete(Request $request, CardManager $cards, string $reference): RedirectResponse
    {
        $card = $this->owned($request, Card::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $cards->forceDelete($request->user(), $card),
            fn () => $this->done('workspace.cards.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, mixed> */
    private function options(Request $request): array
    {
        return [
            'banks' => BankInstitution::query()->ownedBy($request->user())->orderBy('name')->pluck('name', 'id')->all(),
            'bankAccounts' => Account::query()->ownedBy($request->user())->where('account_type', 'bank')->orderBy('name')->get(['id', 'name', 'account_number_last4', 'status'])
                ->mapWithKeys(fn (Account $a) => [$a->id => $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '').($a->status === 'closed' ? ' (closed)' : '')])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'card_type' => ['required', Rule::in(array_keys(CardManager::TYPES))],
            'name' => ['required', 'string', 'max:150'],
            'issuer_bank_institution_id' => ['nullable', 'string', 'size:26'],
            'network' => ['nullable', Rule::in(array_keys(CardManager::NETWORKS))],
            'card_last4' => ['nullable', 'digits:4'],
            'linked_account_id' => ['nullable', 'required_if:card_type,debit', 'string', 'size:26'],
            'credit_limit' => ['nullable', 'regex:'.MoneyInput::POSITIVE],
            'opening_outstanding' => ['nullable', 'required_if:card_type,credit', 'regex:'.MoneyInput::SIGNED],
            'opening_available' => ['nullable', 'required_if:card_type,prepaid', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'opening_outstanding_date' => ['nullable', 'required_unless:card_type,debit', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'],
            'statement_day' => ['nullable', 'integer', 'between:1,31'],
            'payment_due_day' => ['nullable', 'integer', 'between:1,31'],
            'status' => [$creating ? 'nullable' : 'required', Rule::in(array_keys(CardManager::STATUSES))],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'card_last4.digits' => 'Enter only the last 4 digits of the card number — never the full number, expiry, CVV or PIN.',
            'linked_account_id.required_if' => 'Choose the bank account this debit card spends from.',
            'opening_outstanding.required_if' => 'Enter what you owed on the card on the opening date (0 if nothing).',
            'opening_outstanding.regex' => 'Enter an amount such as 12500 or 12500.50.',
            'opening_available.required_if' => 'Enter the balance available on the card on the opening date (0 if empty).',
            'opening_available.regex' => 'Enter an amount such as 2000 or 2000.50.',
            'opening_outstanding_date.required_unless' => 'Enter the opening date. Earlier transactions cannot be recorded for this card.',
            'credit_limit.regex' => 'Enter the credit limit, for example 150000.',
        ];
    }
}
