<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Reporting\ExpenseAnalytics;
use App\Services\Reporting\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Expense analytics (analytics.view) for a period; the signed-in user's records only. */
class AnalyticsController extends Controller
{
    public function __invoke(Request $request, ExpenseAnalytics $analytics): View
    {
        $user = $request->user();
        $period = ReportPeriod::from($request->query(), (string) $user->getKey(), 'fy');

        return view('workspace.analytics.index', ['period' => $period, 'a' => $analytics->for($user, $period)]);
    }
}
