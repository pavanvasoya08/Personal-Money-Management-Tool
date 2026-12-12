<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Security\DeviceTracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The user's own login history and My Activity Log. Users see their own IP and device details (A1-14). */
class HistoryController extends Controller
{
    public const LOGIN_EVENTS = [
        'login_success' => ['Signed in', 'success'],
        'login_failed' => ['Sign-in refused', 'failed'],
        'password_failed' => ['Wrong password', 'failed'],
        'two_factor_failed' => ['Wrong sign-in code', 'failed'],
        'locked' => ['Account locked', 'failed'],
        'logout' => ['Signed out', 'success'],
        'password_changed' => ['Password changed', 'success'],
        'password_reset' => ['Password reset', 'success'],
    ];

    public function logins(Request $request): View
    {
        $filter = $request->query('result');
        $events = match ($filter) {
            'failed' => array_keys(array_filter(self::LOGIN_EVENTS, fn ($e) => $e[1] === 'failed')),
            'success' => array_keys(array_filter(self::LOGIN_EVENTS, fn ($e) => $e[1] === 'success')),
            default => array_keys(self::LOGIN_EVENTS),
        };

        $rows = DB::table('login_histories')->where('user_id', $request->user()->getKey())->whereIn('event', $events)
            ->orderByDesc('created_at')->paginate($this->perPage($request), ['event', 'ip_address', 'user_agent', 'created_at'])->withQueryString();

        return view('account.login-history', ['rows' => $rows, 'events' => self::LOGIN_EVENTS, 'filter' => $filter, 'device' => fn ($agent) => trim((DeviceTracker::browser((string) $agent) ?? '—').' · '.(DeviceTracker::platform((string) $agent) ?? ''), ' ·')]);
    }

    public function activity(Request $request): View
    {
        $rows = DB::table('activity_logs')->where('user_id', $request->user()->getKey())
            ->orderByDesc('created_at')->paginate($this->perPage($request), ['reference', 'event_type', 'module', 'description', 'record_reference', 'result', 'created_at'])->withQueryString();

        return view('account.activity', ['rows' => $rows]);
    }

    private function perPage(Request $request): int
    {
        return in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;
    }
}
