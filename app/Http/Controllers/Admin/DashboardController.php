<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Authorization\PermissionService;
use App\Services\Logging\LogQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Administration dashboard: account and security figures only, each shown only to holders of the matching
 * key (N-1). No financial figure of any user, aggregated or not, ever appears here (A1-01).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, PermissionService $permissions, LogQueries $logs): View
    {
        $actor = $request->user();
        $super = $actor->isSuperAdmin();
        $today = now($actor->settings?->timezone ?? config('pmm.default_user_timezone'))->startOfDay()->utc();

        $regular = fn () => DB::table('users')->where('user_type', 'regular');
        $stats = [];
        if (Gate::allows('admin.users.view')) {
            $stats['regular'] = ['total' => $regular()->count(), 'active' => $regular()->where('status', 'active')->count(), 'inactive' => $regular()->where('status', 'inactive')->count()];
        }
        if (Gate::allows('admin.users.view_status')) {
            $stats['locked'] = $regular()->where('locked_until', '>', now('UTC'))->count();
            $stats['pending'] = $regular()->whereNull('email_verified_at')->count();
        }
        if ($super) {
            $admins = DB::table('users')->where('user_type', 'admin');
            $stats['admins'] = ['total' => (clone $admins)->count(), 'active' => (clone $admins)->where('status', 'active')->count()];
            $stats['accounts'] = DB::table('users')->count();
        }

        $logins = null;
        if (Gate::allows('admin.login_history.view')) {
            $base = fn () => DB::table('admin_login_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')->when(! $super, fn ($q) => $q->where('u.user_type', 'regular'));
            $stats['signins_today'] = $base()->where('v.event', 'login_success')->where('v.created_at', '>=', $today)->count();
            $stats['failed_today'] = $base()->whereIn('v.event', ['login_failed', 'password_failed', 'two_factor_failed'])->where('v.created_at', '>=', $today)->count();
            $logins = $base()->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at')->orderByDesc('v.created_at')->limit(6)->get();
        }

        $activity = Gate::allows('admin.activity.view')
            ? DB::table('admin_activity_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')->when(! $super, fn ($q) => $q->where('u.user_type', 'regular'))
                ->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at', 'v.safe_reference')->orderByDesc('v.created_at')->limit(6)->get()
            : null;

        // Phase 14: the user activity and security summary (event counts only; admin views, A1-14).
        $summary = $logs->summary($actor, 7, Gate::allows('admin.activity.view'), Gate::allows('admin.login_history.view'));

        return view('admin.dashboard', [
            'summary' => $summary,
            'actor' => $actor,
            'super' => $super,
            'stats' => $stats,
            'logins' => $logins,
            'activity' => $activity,
            'myGrants' => $super ? [] : array_values(array_filter($permissions->keysFor($actor), fn ($k) => str_starts_with($k, 'admin.'))),
            'timezone' => $actor->settings?->timezone ?? config('pmm.default_user_timezone'),
        ]);
    }
}
