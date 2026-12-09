<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * User-facing display references (U-9): PREFIX-000001, six digits, growing to seven only after 999,999.
 * Internal ULIDs are never shown as the main identifier. References are allocated by the server
 * (App\Services\References\ReferenceAllocator) and are never editable or reused.
 */
final class DisplayReference
{
    /** Per-user prefixes, numbered independently in each workspace. */
    public const PER_USER = ['TXN', 'ACC', 'CRD', 'CON', 'BNK', 'LND', 'BRW', 'EMI', 'SUB', 'REC', 'BDG', 'GOL', 'SNP', 'NTE', 'ATT', 'REM'];

    /** Global prefixes, numbered across the whole system by database sequences. */
    public const GLOBAL = ['USR', 'ACT', 'AUD'];

    public static function format(string $prefix, int $number): string
    {
        if (! in_array($prefix, [...self::PER_USER, ...self::GLOBAL], true) || $number < 1) {
            throw new InvalidArgumentException('Unknown reference prefix or number.');
        }

        return $prefix.'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    public static function isValid(string $reference): bool
    {
        return (bool) preg_match('/^(?:'.implode('|', [...self::PER_USER, ...self::GLOBAL]).')-\d{6,}$/', $reference);
    }

    /** @return array{prefix: string, number: int} */
    public static function parse(string $reference): array
    {
        if (! self::isValid($reference)) {
            throw new InvalidArgumentException('Not a display reference.');
        }

        [$prefix, $number] = explode('-', $reference, 2);

        return ['prefix' => $prefix, 'number' => (int) $number];
    }
}
