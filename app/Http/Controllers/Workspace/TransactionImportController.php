<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\User;
use App\Services\Finance\DuplicateDetector;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\PossibleDuplicate;
use App\Services\Finance\TransactionManager;
use App\Services\Import\StatementCsv;
use App\Services\Obligations\Clock;
use App\Support\Money;
use App\Support\UserTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * NEW-002 (owner-approved with the condition that the user confirms every row): import a bank or card
 * statement CSV in four steps: upload → choose columns → review → save the ticked rows. Nothing is created
 * automatically: every row starts unticked, possible duplicates need a second tick, and each ticked row is saved
 * through TransactionManager::create() (ownership, opening date, category kind, duplicate check, balances,
 * history). The file is never stored; the parsed rows live in the session until the import ends or is cancelled.
 * Needs transactions.create.
 */
class TransactionImportController extends Controller
{
    use HandlesFinanceRecords;

    private const SESSION = 'pmm_import';

    public function create(Request $request): View
    {
        return view('workspace.transactions.import.upload', ['holdings' => $this->holdings($request->user())]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $user = $request->user();
        $holdings = $this->holdings($user);
        $data = $request->validate([
            'holding' => ['required', 'string', Rule::in(array_keys($holdings))],
            'file' => ['required', 'file', 'max:1024', 'mimes:csv,txt'],
        ], ['holding.in' => 'Choose one of your active accounts or cards.', 'file.mimes' => 'Upload a CSV file (.csv).', 'file.max' => 'The file can be up to 1 MB.']);

        try {
            $csv = StatementCsv::read($data['file']->getRealPath());
        } catch (FinanceRuleViolation $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $request->session()->put(self::SESSION, ['holding' => $data['holding'], 'label' => $holdings[$data['holding']], 'header' => $csv['header'], 'rows' => $csv['rows']]);

        return redirect()->route('workspace.transactions.import.map');
    }

    public function map(Request $request): View|RedirectResponse
    {
        $import = $request->session()->get(self::SESSION);
        if (! is_array($import)) {
            return redirect()->route('workspace.transactions.import.create');
        }

        return view('workspace.transactions.import.map', ['import' => $import, 'guess' => $this->guess($import['header'])]);
    }

    public function review(Request $request, DuplicateDetector $duplicates): RedirectResponse
    {
        $user = $request->user();
        $import = $request->session()->get(self::SESSION);
        if (! is_array($import)) {
            return redirect()->route('workspace.transactions.import.create');
        }
        $columns = array_keys($import['header']);
        $data = $request->validate([
            'date_col' => ['required', 'integer', Rule::in($columns)],
            'date_format' => ['required', Rule::in(array_keys(StatementCsv::DATE_FORMATS))],
            'description_col' => ['nullable', 'integer', Rule::in($columns)],
            'amount_mode' => ['required', Rule::in(['signed', 'split'])],
            'amount_col' => ['required_if:amount_mode,signed', 'nullable', 'integer', Rule::in($columns)],
            'out_sign' => ['required_if:amount_mode,signed', 'nullable', Rule::in(['negative', 'positive'])],
            'debit_col' => ['required_if:amount_mode,split', 'nullable', 'integer', Rule::in($columns)],
            'credit_col' => ['required_if:amount_mode,split', 'nullable', 'integer', Rule::in($columns)],
        ]);
        [$kind, $holdingId] = explode(':', $import['holding'], 2);
        $card = $kind === 'card' ? Card::query()->ownedBy($user)->find($holdingId) : null;
        $tz = Clock::timezone((string) $user->getKey());

        $candidates = [];
        foreach ($import['rows'] as $i => $row) {
            $date = StatementCsv::date((string) ($row[(int) $data['date_col']] ?? ''), $data['date_format']);
            $description = $data['description_col'] !== null ? mb_substr((string) ($row[(int) $data['description_col']] ?? ''), 0, 255) : '';
            // Money out as a negative amount, money in as a positive one.
            if ($data['amount_mode'] === 'split') {
                $out = StatementCsv::amount((string) ($row[(int) $data['debit_col']] ?? ''));
                $in = StatementCsv::amount((string) ($row[(int) $data['credit_col']] ?? ''));
                $signed = $out !== null && Money::compare($out, '0') !== 0 ? Money::negate(ltrim($out, '-')) : ($in !== null && Money::compare($in, '0') !== 0 ? ltrim($in, '-') : null);
            } else {
                $value = StatementCsv::amount((string) ($row[(int) $data['amount_col']] ?? ''));
                $signed = $value === null ? null : ($data['out_sign'] === 'positive' ? Money::negate($value) : $value);
            }
            $problem = match (true) {
                $date === null => 'The date could not be read in the chosen format.',
                $signed === null || Money::compare($signed, '0') === 0 => 'No amount.',
                $card !== null && ! Money::isNegative($signed) => 'Money into a card: record a bill payment as a transfer, or a refund from its expense.',
                default => null,
            };
            $type = $signed !== null && Money::isNegative($signed) ? 'expense' : 'income';
            $amount = $signed !== null ? ltrim($signed, '-') : null;
            $duplicate = false;
            if ($problem === null) {
                $duplicate = $duplicates->matches($user, [
                    'type' => $type, 'amount' => $amount,
                    'occurred_at' => UserTime::toUtc($date.'T12:00', $tz)->format('Y-m-d H:i:s'),
                    'source_account_id' => $kind === 'account' ? $holdingId : null, 'source_card_id' => $kind === 'card' ? $holdingId : null, 'contact_id' => null,
                ]) !== [];
            }
            $candidates[$i] = ['line' => $i + 2, 'date' => $date, 'description' => $description, 'type' => $type, 'amount' => $amount, 'problem' => $problem, 'duplicate' => $duplicate];
        }
        $request->session()->put(self::SESSION.'.candidates', $candidates);

        return redirect()->route('workspace.transactions.import.review-page');
    }

    public function reviewPage(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $import = $request->session()->get(self::SESSION);
        if (! is_array($import) || ! isset($import['candidates'])) {
            return redirect()->route('workspace.transactions.import.create');
        }

        return view('workspace.transactions.import.review', [
            'import' => $import,
            'categories' => $this->categories($user),
        ]);
    }

    public function store(Request $request, TransactionManager $transactions): RedirectResponse
    {
        $user = $request->user();
        $import = $request->session()->get(self::SESSION);
        if (! is_array($import) || ! isset($import['candidates'])) {
            return redirect()->route('workspace.transactions.import.create');
        }
        $data = $request->validate([
            'rows' => ['nullable', 'array'],
            'rows.*.import' => ['nullable', 'in:1'],
            'rows.*.duplicate_ok' => ['nullable', 'in:1'],
            'rows.*.category_id' => ['nullable', 'string', 'size:26'],
            'default_expense' => ['nullable', 'string', 'size:26'],
            'default_income' => ['nullable', 'string', 'size:26'],
        ]);
        $saved = 0;
        $skipped = [];
        foreach ($import['candidates'] as $i => $c) {
            $choice = $data['rows'][$i] ?? [];
            if (($choice['import'] ?? null) !== '1' || $c['problem'] !== null) {
                continue;
            }
            if ($c['duplicate'] && ($choice['duplicate_ok'] ?? null) !== '1') {
                $skipped[] = 'Line '.$c['line'].': looks like an entry you already have (not saved).';

                continue;
            }
            $category = ($choice['category_id'] ?? null) ?: ($c['type'] === 'expense' ? ($data['default_expense'] ?? null) : ($data['default_income'] ?? null));
            try {
                $transactions->create($user, [
                    'type' => $c['type'], 'status' => 'completed', 'occurred_at' => $c['date'].'T12:00', 'amount' => $c['amount'],
                    'holding' => $import['holding'], 'category_id' => $category, 'description' => $c['description'] !== '' ? $c['description'] : null,
                    'confirm_duplicate' => $c['duplicate'],
                ]);
                $saved++;
            } catch (PossibleDuplicate) {
                $skipped[] = 'Line '.$c['line'].': looks like an entry you already have (not saved).';
            } catch (FinanceRuleViolation $e) {
                $skipped[] = 'Line '.$c['line'].': '.$e->getMessage();
            } catch (Throwable $e) {
                report($e);
                $skipped[] = 'Line '.$c['line'].': could not be saved.';
            }
        }
        $request->session()->forget(self::SESSION);

        return redirect()->route('workspace.transactions.index', ['holding' => $import['holding']])
            ->with('toasts', [['title' => $saved.' '.($saved === 1 ? 'transaction' : 'transactions').' imported', 'message' => $skipped === [] ? 'Every ticked row was saved.' : count($skipped).' not saved. '.implode(' ', array_slice($skipped, 0, 5)).(count($skipped) > 5 ? ' …' : ''), 'tone' => $skipped === [] ? 'success' : 'warning']]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return $this->done('workspace.transactions.index', [], 'Import cancelled', 'Nothing was saved.', 'info');
    }

    /** The user's active accounts, credit and prepaid cards: "account:id" => label. @return array<string, string> */
    private function holdings(User $user): array
    {
        $out = [];
        foreach (Account::query()->ownedBy($user)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'account_number_last4']) as $a) {
            $out['account:'.$a->id] = $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '');
        }
        foreach (Card::query()->ownedBy($user)->where('status', 'active')->whereIn('card_type', ['credit', 'prepaid'])->orderBy('name')->get(['id', 'name', 'card_last4', 'card_type']) as $c) {
            $out['card:'.$c->id] = $c->name.' ('.$c->card_type.' card'.($c->card_last4 ? ' ••'.$c->card_last4 : '').')';
        }

        return $out;
    }

    /** Active categories by kind. @return array{expense: array<string, string>, income: array<string, string>} */
    private function categories(User $user): array
    {
        $out = ['expense' => [], 'income' => []];
        foreach (Category::query()->ownedBy($user)->where('is_archived', false)->with('parent')->orderBy('name')->get() as $c) {
            if (isset($out[$c->kind])) {
                $out[$c->kind][$c->id] = ($c->parent ? $c->parent->name.' › ' : '').$c->name;
            }
        }
        foreach ($out as &$list) {
            asort($list);
        }

        return $out;
    }

    /** Likely columns from the header names. @param  list<string>  $header @return array<string, ?int> */
    private function guess(array $header): array
    {
        $find = function (array $words) use ($header): ?int {
            foreach ($header as $i => $name) {
                foreach ($words as $w) {
                    if (str_contains(mb_strtolower($name), $w)) {
                        return $i;
                    }
                }
            }

            return null;
        };

        return [
            'date' => $find(['date']),
            'description' => $find(['narration', 'description', 'details', 'particular', 'remarks']),
            'amount' => $find(['amount']),
            'debit' => $find(['debit', 'withdrawal', 'dr']),
            'credit' => $find(['credit', 'deposit', 'cr']),
        ];
    }
}
