<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Account\HistoryController;
use App\Http\Controllers\Controller;
use App\Services\Logging\AuditLogger;
use App\Services\Logging\LogQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Administrative log screens (A1-14, I-5). Login history and activity read only the two approved views:
 * event, user, timestamp (and a safe reference for activity) — never an IP, device, attempted email,
 * description, amount or other financial detail. An Admin sees Regular Users' events only (N-1). Opening the
 * activity or audit screens is itself written to the audit log (MRD Part 24).
 */
class LogsController extends Controller
{
    public function loginHistory(Request $request, LogQueries $logs): View
    {
        $query = $logs->adminLogins($request->user(), $request->only(['event', 'from', 'to', 'q']));

        return view('admin.logs.login-history', ['rows' => $query->orderByDesc('v.created_at')->paginate($this->perPage($request))->withQueryString(), 'events' => HistoryController::LOGIN_EVENTS]);
    }

    public function activity(Request $request, AuditLogger $audit, LogQueries $logs): View
    {
        $this->auditOpening($request, $audit, 'admin.activity_viewed');
        $query = $logs->adminActivity($request->user(), $request->only(['event', 'from', 'to', 'q']));
        $events = DB::table('admin_activity_view')->distinct()->orderBy('event')->pluck('event')->all();

        return view('admin.logs.activity', ['rows' => $query->orderByDesc('v.created_at')->paginate($this->perPage($request))->withQueryString(), 'events' => $events]);
    }

    public function audit(Request $request, AuditLogger $audit, LogQueries $logs): View
    {
        $this->auditOpening($request, $audit, 'admin.audit_viewed');
        $query = $logs->adminAudit($request->user(), $request->only(['event', 'from', 'to', 'q']));
        $events = DB::table('audit_logs')->distinct()->orderBy('event')->pluck('event')->all();

        return view('admin.logs.audit', ['rows' => $query->orderByDesc('a.created_at')->paginate($this->perPage($request))->withQueryString(), 'events' => $events]);
    }

    /** Record the opening of the screen once (not every page or filter change). */
    private function auditOpening(Request $request, AuditLogger $audit, string $event): void
    {
        if (! $request->hasAny(['page', 'q', 'per_page', 'event', 'from', 'to'])) {
            $audit->log($event, $request->user(), null, 'logs');
        }
    }

    private function perPage(Request $request): int
    {
        return in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;
    }
}
