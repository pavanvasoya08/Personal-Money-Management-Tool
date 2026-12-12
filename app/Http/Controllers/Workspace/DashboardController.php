<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The private financial dashboard of the signed-in account (every account type, N-2). The financial modules
 * and calculations arrive in later phases, so this shows the approved "not available yet" state only — no
 * figures, and never anyone else's data.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('workspace.dashboard', ['user' => $request->user()]);
    }
}
