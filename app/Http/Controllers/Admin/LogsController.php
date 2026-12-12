<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Account\HistoryController;
use App\Http\Controllers\Controller;
use App\Services\Logging\AuditLogger;
use Illuminate\Database\Query\Builder;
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
    public function loginHistory(Request $request): View
    {
        $query = DB::table('admin_login_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')
            ->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at');
        $this->scopeForActor($request, $query);
        $query->when(is_string($request->query('event')) && array_key_exists($request->query('event'), HistoryController::LOGIN_EVENTS), fn ($q) => $q->where('v.event', $request->query('event')));
        $this->search($request, $query);

        return view('admin.logs.login-history', ['rows' => $query->orderByDesc('v.created_at')->paginate($this->perPage($request))->withQueryString(), 'events' => HistoryController::LOGIN_EVENTS]);
    }

    public function activity(Request $request, AuditLogger $audit): View
    {
        $this->auditOpening($request, $audit, 'admin.activity_viewed');

        $query = DB::table('admin_activity_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')
            ->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at', 'v.safe_reference');
        $this->scopeForActor($request, $query);
        $this->search($request, $query);

        return view('admin.logs.activity', ['rows' => $query->orderByDesc('v.created_at')->paginate($this->perPage($request))->withQueryString()]);
    }

    public function audit(Request $request, AuditLogger $audit): View
    {
        $this->auditOpening($request, $audit, 'admin.audit_viewed');

        $query = DB::table('audit_logs as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('users as subject', 'subject.id', '=', 'a.subject_user_id')
            ->select('a.reference', 'a.event', 'a.actor_type', 'a.metadata', 'a.record_reference', 'a.created_at',
                'actor.full_name as actor_name', 'actor.reference as actor_reference', 'subject.full_name as subject_name', 'subject.reference as subject_reference', 'subject.user_type as subject_type');

        if (! $request->user()->isSuperAdmin()) {
            $query->where('subject.user_type', 'regular');
        }
        $query->when($request->filled('q'), function ($q) use ($request): void {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('q')).'%';
            $q->where(fn ($w) => $w->where('a.event', 'like', $term)->orWhere('a.reference', 'like', $term)->orWhere('subject.full_name', 'like', $term)->orWhere('subject.reference', 'like', $term));
        });

        return view('admin.logs.audit', ['rows' => $query->orderByDesc('a.created_at')->paginate($this->perPage($request))->withQueryString()]);
    }

    /** An Admin's granted viewing keys reach Regular User accounts only. */
    private function scopeForActor(Request $request, Builder $query): void
    {
        if (! $request->user()->isSuperAdmin()) {
            $query->where('u.user_type', 'regular');
        }
    }

    private function search(Request $request, Builder $query): void
    {
        $query->when($request->filled('q'), function ($q) use ($request): void {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('q')).'%';
            $q->where(fn ($w) => $w->where('v.user_full_name', 'like', $term)->orWhere('v.user_reference', 'like', $term)->orWhere('v.event', 'like', $term));
        });
    }

    /** Record the opening of the screen once (not every page or filter change). */
    private function auditOpening(Request $request, AuditLogger $audit, string $event): void
    {
        if (! $request->hasAny(['page', 'q', 'per_page', 'event'])) {
            $audit->log($event, $request->user(), null, 'logs');
        }
    }

    private function perPage(Request $request): int
    {
        return in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;
    }
}
