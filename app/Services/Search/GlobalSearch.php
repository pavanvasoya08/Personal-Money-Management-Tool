<?php

namespace App\Services\Search;

use App\Models\User;
use App\Services\Help\HelpLibrary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Global search (MRD Part 26; search.view; matrix: "Each module's search runs only if the user holds that
 * module's view permission, and always within the ownership scope"). Searches the signed-in user's own
 * non-deleted records by reference, name or text, plus the published Help guides they may read.
 *
 * A display reference such as TXN-000012 is matched exactly; other terms match anywhere in the searched
 * columns. Each module returns its match count and the first few results; counts and results come only from the
 * user's own rows of modules they may view, so nothing about other users or other modules can be inferred.
 */
final class GlobalSearch
{
    public const PER_MODULE = 5;

    /**
     * module => [label, permission module, table, searched columns, title SQL, show route, route key column].
     * Titles are names and descriptions of the user's own records (shown to the owner only).
     */
    private const MODULES = [
        'transactions' => ['Transactions', 'transactions', 'transactions', ['reference', 'description', 'notes'], "COALESCE(NULLIF(r.description, ''), 'Transaction')", 'workspace.transactions.show', 'reference'],
        'accounts' => ['Accounts', 'accounts', 'accounts', ['reference', 'name', 'account_number_last4'], 'r.name', 'workspace.accounts.show', 'reference'],
        'cards' => ['Cards', 'cards', 'cards', ['reference', 'name', 'card_last4'], 'r.name', 'workspace.cards.show', 'reference'],
        'contacts' => ['Payees and payers', 'contacts', 'contacts', ['reference', 'name'], 'r.name', 'workspace.contacts.index', null],
        'categories' => ['Categories', 'categories', 'categories', ['name'], 'r.name', 'workspace.categories.index', null],
        'loans' => ['Lending and borrowing', 'loans', 'loans', ['reference', 'notes'], "IF(r.direction = 'lent', 'Money lent', 'Money borrowed')", 'workspace.loans.show', 'reference'],
        'emi' => ['EMI plans', 'emi', 'emis', ['reference', 'name'], 'r.name', 'workspace.emi.show', 'reference'],
        'subscriptions' => ['Subscriptions', 'subscriptions', 'subscriptions', ['reference', 'name'], 'r.name', 'workspace.subscriptions.show', 'reference'],
        'recurring' => ['Recurring transactions', 'recurring', 'recurring_rules', ['reference', 'name', 'description'], 'r.name', 'workspace.recurring.show', 'reference'],
        'budgets' => ['Budgets', 'budgets', 'budgets', ['reference', 'name'], 'r.name', 'workspace.budgets.show', 'reference'],
        'goals' => ['Goals', 'goals', 'goals', ['reference', 'name', 'notes'], 'r.name', 'workspace.goals.show', 'reference'],
        'notes' => ['Notes', 'notes', 'notes', ['reference', 'title', 'body_text'], 'r.title', 'workspace.notes.show', 'reference'],
        'documents' => ['Documents', 'documents', 'attachments', ['reference', 'title', 'original_filename'], 'r.title', 'workspace.documents.show', 'reference'],
        'reminders' => ['Reminders', 'reminders', 'reminders', ['reference', 'title'], 'r.title', 'workspace.reminders.index', null],
        'tags' => ['Tags', 'categories', 'tags', ['name'], 'r.name', 'workspace.tags.index', null],
    ];

    public function __construct(private readonly HelpLibrary $help) {}

    /** @return array<string, array{label: string, count: int, items: list<array{title: string, reference: ?string, url: ?string}>, more: ?string}> */
    public function search(User $user, string $term): array
    {
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? '');
        if (mb_strlen($term) < 2) {
            return [];
        }
        $term = mb_substr($term, 0, 100);
        $isReference = preg_match('/^[A-Za-z]{3}-\d{1,12}$/', $term) === 1;
        $like = '%'.addcslashes($term, '\\%_').'%';
        $results = [];

        foreach (self::MODULES as $key => [$label, $module, $table, $columns, $title, $route, $routeKey]) {
            if (! Gate::forUser($user)->allows($module.'.view')) {
                continue;
            }
            $q = DB::table($table.' as r')->where('r.user_id', $user->getKey())->whereNull('r.deleted_at');
            if ($isReference) {
                if (! in_array('reference', $columns, true)) {
                    continue;
                }
                $q->where('r.reference', strtoupper($term));
            } else {
                $q->where(fn ($w) => collect($columns)->each(fn ($c) => $w->orWhere('r.'.$c, 'like', $like)));
            }
            $count = (clone $q)->count();
            if ($count === 0) {
                continue;
            }
            $hasReference = in_array('reference', $columns, true);
            $rows = $q->orderByDesc('r.updated_at')->limit(self::PER_MODULE)
                ->get(array_filter(['r.id', $hasReference ? 'r.reference' : null, DB::raw($title.' AS title')]));
            $results[$key] = [
                'label' => $label,
                'count' => $count,
                'items' => $rows->map(fn ($r) => [
                    'title' => (string) $r->title,
                    'reference' => $hasReference ? (string) $r->reference : null,
                    'url' => $routeKey ? route($route, $r->{$routeKey}) : route($route, ['q' => $term]),
                ])->all(),
                'more' => $this->moreUrl($key, $term),
            ];
        }

        if (! $isReference && Gate::forUser($user)->allows('help.view')) {
            $articles = $this->help->search($user, $term);
            if ($articles->isNotEmpty()) {
                $results['help'] = [
                    'label' => 'Help & Guides',
                    'count' => $articles->count(),
                    'items' => $articles->take(self::PER_MODULE)->map(fn ($a) => ['title' => $a->title, 'reference' => null, 'url' => route('help.show', $a->slug)])->values()->all(),
                    'more' => route('help.index', ['q' => $term]),
                ];
            }
        }

        return $results;
    }

    /** The module's own list with the same search, where the list has one. */
    private function moreUrl(string $module, string $term): ?string
    {
        $routes = ['transactions' => 'workspace.transactions.index', 'contacts' => 'workspace.contacts.index', 'categories' => 'workspace.categories.index',
            'notes' => 'workspace.notes.index', 'documents' => 'workspace.documents.index', 'reminders' => 'workspace.reminders.index', 'tags' => 'workspace.tags.index',
            'accounts' => 'workspace.accounts.index', 'cards' => 'workspace.cards.index'];

        return isset($routes[$module]) ? route($routes[$module], ['q' => $term] + ($module === 'documents' ? ['show' => 'all'] : [])) : null;
    }
}
