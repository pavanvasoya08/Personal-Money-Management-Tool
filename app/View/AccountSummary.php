<?php

namespace App\View;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * The few non-financial account details the header shows for the signed-in user (name, email, account type,
 * profile photo, unread notification count). Never another user's data.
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
            'photo' => self::photoUrl($user),
            'unread_notifications' => Route::has('notifications.index') && Gate::forUser($user)->allows('notifications.view') ? $user->unreadNotifications()->count() : 0,
            'notifications_url' => Route::has('notifications.index') && Gate::forUser($user)->allows('notifications.view') ? route('notifications.index') : null,
            'links' => $links,
            'logout_url' => Route::has('logout') ? route('logout') : null,
        ];
    }

    /**
     * The signed-in user's own profile photo (private route), or null. The stored path is part of the query, so a
     * new photo is never hidden behind an older copy in the browser.
     */
    public static function photoUrl(User $user): ?string
    {
        if ($user->profile_photo_path === null || ! Route::has('profile-photo')) {
            return null;
        }

        return route('profile-photo', ['reference' => $user->reference, 'v' => substr(sha1((string) $user->profile_photo_path), 0, 10)]);
    }
}
