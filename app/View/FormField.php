<?php

namespace App\View;

/** Naming helpers for form components: HTML ids and validation-error keys from field names. */
final class FormField
{
    /** "splits[0][amount]" -> "splits-0-amount" */
    public static function id(string $name): string
    {
        return trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) ?? $name, '-');
    }

    /** "splits[0][amount]" -> "splits.0.amount" (the key Laravel's validator uses). */
    public static function errorKey(string $name): string
    {
        return rtrim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    }
}
