<?php

namespace App\Services\Logging;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the owner's My Activity Log (activity_logs, append-only, kept 5 years). The ACT- reference comes
 * from the database sequence trigger. Rows marked admin-visible reach administrators only through
 * admin_activity_view (event, user, timestamp, safe reference — A1-14); description and changes never do.
 * Never pass passwords, codes, tokens or financial values in $changes unless the module's rules allow the
 * owner to see them.
 */
final class ActivityLogger
{
    /**
     * @param  array<string, mixed>|null  $changes
     */
    public function log(
        User|string $owner,
        string $event,
        string $module,
        string $description,
        User|string|null $actor = null,
        bool $adminVisible = false,
        ?string $safeReference = null,
        ?string $recordType = null,
        ?string $recordId = null,
        ?string $recordReference = null,
        ?array $changes = null,
        string $result = 'success',
    ): void {
        $request = request();

        DB::table('activity_logs')->insert([
            'id' => (string) Str::ulid(),
            'user_id' => $owner instanceof User ? $owner->getKey() : $owner,
            'actor_id' => $actor instanceof User ? $actor->getKey() : $actor,
            'event_type' => $event,
            'module' => $module,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'record_reference' => $recordReference,
            'description' => Str::limit($description, 250, ''),
            'changes' => $changes === null ? null : json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'safe_reference' => $safeReference,
            'is_admin_visible' => $adminVisible,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 250, '') : null,
            'result' => $result,
            'created_at' => now('UTC'),
        ]);
    }
}
