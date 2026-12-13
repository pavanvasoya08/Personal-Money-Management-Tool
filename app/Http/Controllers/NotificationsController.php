<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The signed-in user's own dashboard notifications (header bell): budget alerts and goals achieved (Phase 8).
 * Only rows whose notifiable is the signed-in account are ever read; nobody else's notifications are reachable.
 */
class NotificationsController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $request->user()->getKey())
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25);
        $notifications->getCollection()->transform(function ($row) {
            $row->data = json_decode((string) $row->data, true) ?: [];

            return $row;
        });

        return view('notifications.index', ['notifications' => $notifications]);
    }

    /** Mark one as read and open what it is about (only links inside this application). */
    public function open(Request $request, string $id): RedirectResponse
    {
        $row = DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $request->user()->getKey())->where('id', $id)->first();
        abort_if($row === null, 404);
        DB::table('notifications')->where('id', $id)->whereNull('read_at')->update(['read_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $url = (string) (json_decode((string) $row->data, true)['url'] ?? '');

        return Str::startsWith($url, url('/').'/') ? redirect()->to($url) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $request->user()->getKey())->whereNull('read_at')
            ->update(['read_at' => now('UTC'), 'updated_at' => now('UTC')]);

        return back()->with('toasts', [['title' => 'All marked as read', 'tone' => 'success']]);
    }
}
