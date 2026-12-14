<?php

namespace App\Services\Planning;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dashboard notifications (D-12: always on, cannot be switched off) written straight into the user's own
 * notifications rows, in the same database transaction as the change that caused them, so a repeat check can
 * see them at once and never sends a second one. The optional email is a separate, queued notification.
 * Only the owner sees these rows (header bell → Notifications).
 */
final class DashboardNotifier
{
    /**
     * @param  array<string, mixed>  $data  kind, title, message, url and the keys used to avoid repeats
     */
    public function notify(User $user, string $type, array $data): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table('notifications')->insert([
            'id' => (string) Str::ulid(),
            'type' => $type,
            'notifiable_type' => 'user',
            'notifiable_id' => $user->getKey(),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** Whether the user already has a notification of $type whose data matches every key in $match. */
    public function exists(User $user, string $type, array $match): bool
    {
        $query = DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $user->getKey())->where('type', $type);
        foreach ($match as $key => $value) {
            $query->where('data->'.$key, $value);
        }

        return $query->exists();
    }
}
