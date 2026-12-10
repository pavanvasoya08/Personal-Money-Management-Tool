<?php

namespace App\View;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The few non-financial account details the header shows for the signed-in user (name, email, account type,
 * unread notification count). Never another user's data.
 */
final class AccountSummary
{
    /** @return array<string, mixed>|null */
    public static function for(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $links = [];
        foreach (config('pmm-navigation.account', []) as $link) {
            if (Route::has($link['route'])) {
                $links[] = ['label' => $link['label'], 'icon' => $link['icon'], 'href' => route($link['route'])];
            }
        }

        return [
            'name' => $user->full_name,
            'email' => $user->email,
            'type_label' => $user->user_type?->label() ?? '',
            'unread_notifications' => Route::has('notifications.index') ? $user->unreadNotifications()->count() : 0,
            'notifications_url' => Route::has('notifications.index') ? route('notifications.index') : null,
            'links' => $links,
            'logout_url' => Route::has('logout') ? route('logout') : null,
        ];
    }
}
