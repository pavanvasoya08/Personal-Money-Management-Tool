<?php

namespace App\Services\Logging;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes audit_logs (append-only, kept 8 years): administrative and security-relevant changes. Metadata is
 * non-sensitive only — field names, never values; permission keys; sources. Never a password, code, token,
 * secret, email address, mobile number or financial value.
 */
final class AuditLogger
{
    private const FORBIDDEN_KEYS = ['password', 'token', 'code', 'otp', 'secret', 'email', 'mobile', 'amount', 'value', 'old', 'new'];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(string $event, ?User $actor, ?User $subject = null, ?string $module = null, array $metadata = [], ?string $recordType = null, ?string $recordReference = null): void
    {
        foreach (array_keys($metadata) as $key) {
            if (in_array(Str::lower((string) $key), self::FORBIDDEN_KEYS, true)) {
                throw new \InvalidArgumentException("Audit metadata may not contain '{$key}'.");
            }
        }

        DB::table('audit_logs')->insert([
            'id' => (string) Str::ulid(),
            'actor_id' => $actor?->getKey(),
            'actor_type' => $actor?->user_type?->value ?? 'system',
            'event' => $event,
            'module' => $module,
            'subject_user_id' => $subject?->getKey(),
            'record_type' => $recordType,
            'record_reference' => $recordReference,
            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'ip_address' => request()?->ip(),
            'created_at' => now('UTC'),
        ]);
    }
}
