<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\FinancialSnapshot;
use App\Models\SnapshotRevision;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Snapshots\SnapshotFigures;
use App\Services\Snapshots\SnapshotManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Financial Snapshot Dashboard (MRD Part 18): one completed month — the frozen snapshot if it exists, otherwise
 * the month's Live Data (U-1), calculated the same way and labelled as not yet frozen. Lists the snapshot
 * history and the revisions of the open snapshot. Only the signed-in user's own snapshots exist here.
 */
class SnapshotsController extends Controller
{
    public function index(Request $request, SnapshotManager $manager, SnapshotFigures $figures): View
    {
        $user = $request->user();
        $userId = (string) $user->getKey();
        [$y, $m] = SnapshotManager::currentMonth($userId);
        $default = sprintf('%04d-%02d', $m === 1 ? $y - 1 : $y, $m === 1 ? 12 : $m - 1);
        $month = (string) $request->query('month', $default);
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $parts) || ! SnapshotManager::completed($userId, (int) $parts[1], (int) $parts[2]) || (int) $parts[1] < 1970) {
            $month = $default;
            preg_match('/^(\d{4})-(\d{2})$/', $month, $parts);
        }
        [$year, $mon] = [(int) $parts[1], (int) $parts[2]];

        $snapshot = $manager->find($user, $year, $mon);
        $data = ['month' => $month, 'period' => SnapshotFigures::month($year, $mon), 'snapshot' => $snapshot, 'months' => $this->months($userId, $y, $m)];
        if ($snapshot) {
            $revisions = SnapshotRevision::query()->ownedBy($user)->where('snapshot_id', $snapshot->getKey())->orderByDesc('created_at')->get();
            $compare = $request->filled('compare') ? $revisions->firstWhere('id', (string) $request->query('compare')) : null;
            $changed = $manager->sourceChanged($user, $snapshot);
            $data += [
                'figures' => (array) $snapshot->figures,
                'headline' => SnapshotManager::stored($snapshot)['headline'],
                'changed' => $changed,
                'changed_at' => $changed ? $figures->changedAt($userId, $year, $mon, $snapshot->updated_at->format('Y-m-d H:i:s')) : null,
                'revisions' => $revisions,
                'compare' => $compare && ! empty($compare->previous_figures['figures']) ? $compare : null,
            ];
        } else {
            $built = $figures->build($user, $year, $mon);
            $data += ['figures' => $built['figures'], 'headline' => $built['headline'], 'changed' => false, 'changed_at' => null, 'revisions' => collect(), 'compare' => null];
        }
        $data['history'] = FinancialSnapshot::query()->ownedBy($user)->orderByDesc('period_year')->orderByDesc('period_month')
            ->get(['id', 'reference', 'period_year', 'period_month', 'version', 'generated_by', 'generated_at', 'total_income', 'total_expense', 'net_savings', 'net_worth']);

        return view('workspace.snapshots.index', $data);
    }

    public function store(Request $request, SnapshotManager $manager): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        [$year, $month] = array_map('intval', explode('-', $data['month']));
        try {
            $existing = $manager->find($request->user(), $year, $month);
            $snapshot = $manager->generate($request->user(), $year, $month, 'user');
        } catch (FinanceRuleViolation $e) {
            return back()->withErrors(['month' => $e->getMessage()]);
        }

        return redirect()->route('workspace.snapshots.index', ['month' => $data['month']])->with('toasts', [[
            'title' => $existing ? 'Snapshot already exists' : 'Snapshot created',
            'message' => $existing ? 'A month gets one snapshot; it was not replaced.' : $snapshot->reference.' is frozen. Later changes to this month will be flagged.', 'tone' => $existing ? 'info' : 'success',
        ]]);
    }

    public function recalculate(Request $request, SnapshotManager $manager, string $reference): RedirectResponse
    {
        $snapshot = FinancialSnapshot::query()->ownedBy($request->user())->where('reference', $reference)->firstOrFail();
        $data = $request->validate([
            'confirm' => ['accepted'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['confirm.accepted' => 'Tick the box to confirm the recalculation.']);
        $updated = $manager->recalculate($request->user(), $snapshot, $data['reason'] ?? null);

        return redirect()->route('workspace.snapshots.index', ['month' => sprintf('%04d-%02d', $updated->period_year, $updated->period_month)])->with('toasts', [[
            'title' => 'Snapshot recalculated', 'message' => 'Now version '.$updated->version.'. The previous figures are kept in its history.', 'tone' => 'success',
        ]]);
    }

    /** Completed months to choose from, newest first: from the user's first record, at most 10 years. @return list<string> */
    private function months(string $userId, int $y, int $m): array
    {
        $first = collect([
            DB::table('accounts')->where('user_id', $userId)->whereNull('deleted_at')->min('opening_balance_date'),
            DB::table('transactions')->where('user_id', $userId)->whereNull('deleted_at')->min('occurred_at'),
            DB::table('financial_snapshots')->where('user_id', $userId)->selectRaw("MIN(CONCAT(period_year, '-', LPAD(period_month, 2, '0'), '-01')) AS v")->value('v'),
        ])->filter()->map(fn ($v) => substr((string) $v, 0, 7))->min();
        $out = [];
        $cursor = $y * 12 + $m - 2; // previous month, zero-based months
        $stop = $first ? max((int) substr($first, 0, 4) * 12 + (int) substr($first, 5, 2) - 1, $cursor - 119) : $cursor - 11;
        for ($i = $cursor; $i >= $stop; $i--) {
            $out[] = sprintf('%04d-%02d', intdiv($i, 12), $i % 12 + 1);
        }

        return $out;
    }
}
