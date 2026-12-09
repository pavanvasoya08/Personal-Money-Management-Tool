<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Log tap: removes secrets and private financial details from the context of every technical log entry
 * (passwords, one-time codes, tokens, amounts, descriptions, notes, card or account numbers). Technical logs
 * are not the login, activity, audit or correction histories, which have their own tables and rules.
 */
class RedactSensitiveContext
{
    public const KEYS = [
        'password', 'password_confirmation', 'current_password', 'new_password', 'otp', 'code', 'code_hash',
        'token', 'token_hash', '_token', 'remember_token', 'secret', 'api_key', 'authorization', 'cookie',
        'amount', 'amount_due', 'amount_paid', 'balance', 'description', 'notes', 'note', 'body_html', 'body_text',
        'card_number', 'account_number', 'cvv', 'pin',
    ];

    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(function (LogRecord $record): LogRecord {
            return $record->with(context: self::redact($record->context), extra: self::redact($record->extra));
        });
    }

    /** @param array<mixed> $data */
    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::KEYS, true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }
}
