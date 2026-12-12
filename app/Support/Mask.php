<?php

namespace App\Support;

/** Masked contact details for notices and screens (OM-03): p•••@example.com, ••••••4321. */
final class Mask
{
    public static function email(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }

    public static function mobile(?string $mobile): string
    {
        $digits = preg_replace('/\D/', '', (string) $mobile) ?? '';

        return $digits === '' ? '' : str_repeat('•', max(0, strlen($digits) - 4)).substr($digits, -4);
    }
}
