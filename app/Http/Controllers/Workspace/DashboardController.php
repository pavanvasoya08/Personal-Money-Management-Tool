<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Card;
use App\Models\Transaction;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\ObligationOverview;
use App\Services\Reporting\CurrentPosition;
use App\Services\Reporting\LifetimeFigures;
use App\Support\UserTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The private financial dashboard of the signed-in account (every account type, N-2; MRD Part 13): lifetime
 * figures, the current financial position with net worth, what is waiting and coming up, the latest
 * transactions, notifications and activity. Every figure comes from the shared reporting services, and only the
 * signed-in user's own records are read; no administrative permission reaches anyone else's.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ObligationOverview $overview, LifetimeFigures $lifetime, CurrentPosition $position, PeriodTotals $totals): View
    {
        $user = $request->user();
        $grouping = array_key_exists((string) $request->query('trend'), LifetimeFigures::GROUPINGS) ? (string) $request->query('trend') : 'month';
        $canTransactions = $user->can('transactions.view');

        $userId = (string) $user->getKey();
        $month = $totals->currentMonth($user);
        // UX-005: the first steps, ticked from what the user already has (nothing is stored; the card disappears
        // once the two required steps are done). Each step is offered only with its create permission.
        $has = fn (string $table) => DB::table($table)->where('user_id', $userId)->whereNull('deleted_at')->exists();
        $steps = array_values(array_filter([
            $user->can('accounts.create') || $has('accounts') ? ['Add a bank or cash account with its balance on a start date', $has('accounts'), 'workspace.accounts.create', true] : null,
            $user->can('transactions.create') || $has('transactions') ? ['Record your first income or expense', $has('transactions'), 'workspace.transactions.create', true] : null,
            $user->can('cards.create') ? ['Add a credit card, if you use one', $has('cards'), 'workspace.cards.create', false] : null,
            $user->can('budgets.create') ? ['Set a monthly budget', $has('budgets'), 'workspace.budgets.create', false] : null,
            $user->can('goals.create') ? ['Start a savings goal', $has('goals'), 'workspace.goals.create', false] : null,
        ]));
        $required = array_filter($steps, fn ($step) => $step[3]);
        $showSteps = $required !== [] && collect($required)->contains(fn ($step) => ! $step[1]);

        // Calm dashboard (owner-picked direction A; phones: direction C): greeting, accounts and cards at a glance,
        // the card to pay from Quick actions, and the latest entries grouped by local day.
        $tz = Clock::timezone($userId);
        $now = new DateTimeImmutable('now', new DateTimeZone($tz));
        $hour = (int) $now->format('G');
        $accounts = $user->can('accounts.view') ? Account::query()->ownedBy($user)->where('status', 'active')->orderByDesc('current_balance')
            ->get(['id', 'reference', 'name', 'account_type', 'account_number_last4', 'current_balance']) : collect();
        $cards = $user->can('cards.view') ? Card::query()->ownedBy($user)->where('status', 'active')->whereIn('card_type', ['credit', 'prepaid'])->orderBy('name')
            ->get(['id', 'reference', 'name', 'card_type', 'card_last4', 'credit_limit', 'current_outstanding', 'payment_due_day']) : collect();
        $credit = $cards->where('card_type', 'credit')->values();
        $latest = $canTransactions ? Transaction::query()->ownedBy($user)->with(TransactionsController::relations())
            ->orderByDesc('occurred_at')->orderByDesc('created_at')->limit(8)->get() : collect();

        return view('workspace.dashboard', [
            'user' => $user,
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'),
            'today' => $now->format('l, j F'),
            'accounts' => $accounts,
            'cards' => $cards,
            'payCard' => $credit->count() === 1 ? $credit->first() : null,
            'recentDays' => $latest->groupBy(fn (Transaction $t) => UserTime::toLocal($t->occurred_at, $tz)->format('Y-m-d')),
            'todayDate' => $now->format('Y-m-d'),
            'yesterdayDate' => $now->modify('-1 day')->format('Y-m-d'),
            // UX-006: this month at the top (same PeriodTotals as the Transactions page), above the lifetime figures.
            'month' => $user->can('transactions.view') ? $month + $totals->forPeriod($user, $month['from'], $month['to']) : null,
            'steps' => $showSteps ? $steps : [],
            'overview' => $overview->for($user),
            'lifetime' => $lifetime->for($user),
            'trend' => $lifetime->trend($user, $grouping),
            'position' => $position->for($user),
            'latest' => $latest,
            'notifications' => $user->can('notifications.view') ? DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $user->getKey())
                ->orderByDesc('created_at')->limit(5)->get(['id', 'type', 'data', 'read_at', 'created_at'])->map(function ($n) {
                    $n->data = json_decode((string) $n->data, true) ?: [];

                    return $n;
                }) : collect(),
            'activity' => $user->can('my_activity.view') ? DB::table('activity_logs')->where('user_id', $user->getKey())
                ->orderByDesc('created_at')->limit(5)->get(['description', 'module', 'record_reference', 'result', 'created_at']) : collect(),
        ]);
    }
}
