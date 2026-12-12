<?php

namespace App\Services\Logging;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes login_histories (append-only, kept 2 years, I-5). Approved events only. No password, code, token or
 * session identifier is ever stored. The attempted email is kept only for unknown-account failures, is shown
 * only to its owner, and never appears in an administrative projection (A1-14).
 */
final class LoginHistoryRecorder
{
    public const EVENTS = ['login_success', 'login_failed', 'logout', 'password_failed', 'password_changed', 'two_factor_failed', 'locked', 'password_reset'];

    public function record(string $event, ?User $user, ?Request $request = null, ?string $emailAttempted = null, ?string $deviceId = null): void
    {
        if (! in_array($event, self::EVENTS, true)) {
            throw new \InvalidArgumentException("Unknown login history event {$event}.");
        }

        $request ??= request();

        DB::table('login_histories')->insert([
            'id' => (string) Str::ulid(),
            'user_id' => $user?->getKey(),
            'email_attempted' => $user === null && $emailAttempted !== null ? Str::limit(Str::lower($emailAttempted), 188, '') : null,
            'event' => $event,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 250, '') : null,
            'device_id' => $deviceId,
            'created_at' => now('UTC'),
        ]);
    }
}
