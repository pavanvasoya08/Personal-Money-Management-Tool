<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Reporting\NetWorth;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Net Worth (Tracked Accounts), D-10: assets and liabilities from the signed-in user's own accounts, cards,
 * loans and EMI plans, worked out by the shared NetWorth service. Never anyone else's records.
 */
class NetWorthController extends Controller
{
    public function __invoke(Request $request, NetWorth $netWorth): View
    {
        return view('workspace.net-worth.index', ['worth' => $netWorth->for($request->user())]);
    }
}
