<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Reporting\MonthComparison;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Month-to-month comparison (month_comparison.view): ?month=YYYY-MM against ?with=YYYY-MM; own records only. */
class MonthComparisonController extends Controller
{
    public function __invoke(Request $request, MonthComparison $comparison): View
    {
        $user = $request->user();
        [$month, $with] = MonthComparison::months($request->query(), (string) $user->getKey());

        return view('workspace.month-comparison.index', ['c' => $comparison->compare($user, $month, $with, (string) $request->query('group', 'category'))]);
    }
}
