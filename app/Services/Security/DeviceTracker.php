<?php

namespace App\Services\Security;

use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Remembers the devices an account signs in from (user_devices). A device the account has never used
 * before triggers a security email, except on the account's very first sign-in.
 */
final class DeviceTracker
{
    /** @return string the user_devices id */
    public function seen(User $user, Request $request, bool $firstSignIn): string
    {
        $agent = (string) $request->userAgent();
        $hash = hash_hmac('sha256', $user->getKey().'|'.$agent, (string) config('app.key'));
        $now = now('UTC');

        $existing = DB::table('user_devices')->where('user_id', $user->getKey())->where('device_hash', $hash)->first(['id']);
        if ($existing !== null) {
            DB::table('user_devices')->where('id', $existing->id)->update(['last_seen_at' => $now, 'last_ip' => $request->ip(), 'revoked_at' => null, 'updated_at' => $now]);

            return $existing->id;
        }

        $id = (string) Str::ulid();
        DB::table('user_devices')->insert([
            'id' => $id,
            'user_id' => $user->getKey(),
            'device_hash' => $hash,
            'browser' => self::browser($agent),
            'platform' => self::platform($agent),
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'last_ip' => $request->ip(),
            'created_by' => $user->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (! $firstSignIn) {
            $user->notify(new SecurityNotice('new_device'));
        }

        return $id;
    }

    public static function browser(string $agent): ?string
    {
        foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $needle => $name) {
            if (str_contains($agent, $needle)) {
                return $name;
            }
        }

        return $agent === '' ? null : 'Other browser';
    }

    public static function platform(string $agent): ?string
    {
        foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $needle => $name) {
            if (str_contains($agent, $needle)) {
                return $name;
            }
        }

        return $agent === '' ? null : 'Other device';
    }
}
