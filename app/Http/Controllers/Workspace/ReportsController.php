<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Obligations\Clock;
use App\Services\Reporting\Breakdown;
use App\Services\Reporting\ReportPeriod;
use App\Services\Reporting\SmartReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Smart reports (reports.view): the summary for a period grouped one way, or the statement of the period's
 * transactions. Only the signed-in user's records; exporting needs reports.export.
 */
class ReportsController extends Controller
{
    public function __invoke(Request $request, SmartReport $reports): View
    {
        $user = $request->user();
        $period = ReportPeriod::from($request->query(), (string) $user->getKey());
        $kind = array_key_exists((string) $request->query('kind'), SmartReport::KINDS) ? (string) $request->query('kind') : 'summary';
        $group = array_key_exists((string) $request->query('group'), Breakdown::DIMENSIONS) ? (string) $request->query('group') : 'category';

        $data = ['period' => $period, 'kind' => $kind, 'group' => $group];
        if ($kind === 'statement') {
            $tz = Clock::timezone((string) $user->getKey());
            $page = $reports->statementQuery($user, $period)->paginate(50)->withQueryString();
            $page->getCollection()->transform(fn ($t) => SmartReport::statementLine($t, $tz));
            $data += ['statement' => $page, 'totals' => $reports->summary($user, $period, 'category')['totals']];
        } else {
            $data += ['report' => $reports->summary($user, $period, $group)];
        }

        return view('workspace.reports.index', $data);
    }
}
