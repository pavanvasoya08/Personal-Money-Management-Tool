<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Administration dashboard, laid out as on the owner-approved design canvas: four account and security figures,
 * the latest activity and what needs attention (locked accounts, accounts waiting for password setup). Each part
 * is shown only to holders of the matching key (N-1). No financial figure of any user, aggregated or not, ever
 * appears here (A1-01).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $actor = $request->user();
        $super = $actor->isSuperAdmin();
        $today = now($actor->settings?->timezone ?? config('pmm.default_user_timezone'))->startOfDay()->utc();

        $regular = fn () => DB::table('users')->where('user_type', 'regular');
        $stats = [];
        if (Gate::allows('admin.users.view')) {
            $stats['regular'] = ['total' => $regular()->count(), 'month' => $regular()->where('created_at', '>=', now($actor->settings?->timezone ?? config('pmm.default_user_timezone'))->startOfMonth()->utc())->count()];
        }
        $attention = null;
        if (Gate::allows('admin.users.view_status')) {
            $locked = $regular()->where('locked_until', '>', now('UTC'));
            $stats['locked'] = (clone $locked)->count();
            $attention = [
                'locked' => $locked->orderByDesc('locked_until')->limit(5)->get(['reference', 'full_name', 'locked_until']),
                'pending' => $regular()->whereNull('email_verified_at')->count(),
            ];
        }

        if (Gate::allows('admin.login_history.view')) {
            $base = fn () => DB::table('admin_login_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')->when(! $super, fn ($q) => $q->where('u.user_type', 'regular'));
            $stats['signins_today'] = $base()->where('v.event', 'login_success')->where('v.created_at', '>=', $today)->count();
            $stats['failed_today'] = $base()->whereIn('v.event', ['login_failed', 'password_failed', 'two_factor_failed'])->where('v.created_at', '>=', $today)->count();
        }

        $activity = Gate::allows('admin.activity.view')
            ? DB::table('admin_activity_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')->when(! $super, fn ($q) => $q->where('u.user_type', 'regular'))
                ->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at', 'v.safe_reference')->orderByDesc('v.created_at')->limit(6)->get()
            : null;

        return view('admin.dashboard', [
            'super' => $super,
            'stats' => $stats,
            'activity' => $activity,
            'attention' => $attention,
        ]);
    }
}
