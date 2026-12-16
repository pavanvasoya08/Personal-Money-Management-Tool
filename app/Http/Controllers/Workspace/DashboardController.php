<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\Obligations\ObligationOverview;
use App\Services\Reporting\CurrentPosition;
use App\Services\Reporting\LifetimeFigures;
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
    public function __invoke(Request $request, ObligationOverview $overview, LifetimeFigures $lifetime, CurrentPosition $position): View
    {
        $user = $request->user();
        $grouping = array_key_exists((string) $request->query('trend'), LifetimeFigures::GROUPINGS) ? (string) $request->query('trend') : 'month';
        $canTransactions = $user->can('transactions.view');

        return view('workspace.dashboard', [
            'user' => $user,
            'overview' => $overview->for($user),
            'lifetime' => $lifetime->for($user),
            'trend' => $lifetime->trend($user, $grouping),
            'position' => $position->for($user),
            'latest' => $canTransactions ? Transaction::query()->ownedBy($user)->with(TransactionsController::relations())
                ->orderByDesc('occurred_at')->orderByDesc('created_at')->limit(10)->get() : collect(),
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
