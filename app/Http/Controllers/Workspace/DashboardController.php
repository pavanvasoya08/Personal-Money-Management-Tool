<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Obligations\ObligationOverview;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The private financial dashboard of the signed-in account (every account type, N-2). The full dashboard arrives
 * in Phase 10; Phase 9 adds what is waiting and coming up (recurring entries to confirm, subscriptions, EMI
 * installments, loans), with expected amounts kept apart from actual figures. Never anyone else's data.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ObligationOverview $overview): View
    {
        return view('workspace.dashboard', ['user' => $request->user(), 'overview' => $overview->for($request->user())]);
    }
}
