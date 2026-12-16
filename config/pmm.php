<?php

use App\Models\Account;
use App\Models\Card;
use App\Models\Emi;
use App\Models\Goal;
use App\Models\Loan;
use App\Models\Note;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;

/*
| Personal Money Management — application defaults (MRD v1.5, Addendum A1, Project Owner confirmations).
| These are presentation and setup defaults only; the authoritative per-user values live in user_settings
| and the system values in application_settings.
*/

return [

    'name' => 'Personal Money Management',

    // INR only (A1-08). There is no currency column and no currency switch.
    'currency' => 'INR',

    // English only in version 1 (R-3).
    'locale' => 'en',

    // Storage is always UTC; this is only the default display timezone copied into user_settings for new
    // accounts (confirmed by the Project Owner, 9 Dec 2026). Never used as the server or database timezone.
    'default_user_timezone' => env('PMM_DEFAULT_USER_TIMEZONE', 'Asia/Kolkata'),

    // New users start their financial year in April; each user can change it (D-13).
    'default_fy_start_month' => 4,

    // System defaults for payment reminders (Phase 9), used when the user leaves "Reminder timing" empty in
    // Preferences: tell the user this many days before a due date, and repeat while overdue this often.
    'reminders' => [
        'lead_days' => 3,
        'overdue_repeat_days' => 3,
    ],

    // Browser UI colour for the PWA manifest and <meta name="theme-color">; mirrors --pmm-primary in
    // resources/css/tokens.css (the only place colours are defined for the interface itself).
    'theme_color' => '#2a85ff',

    'date_format' => 'd M Y',
    'time_format' => 'h:i A',

    // Database connection used for the approved MariaDB schema.
    'database' => [
        'engine' => 'InnoDB',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'timezone' => '+00:00',
    ],

    // Morph aliases stored in taggables, note_links and attachments (Schema Document) and notifications.
    'morph_map' => [
        'user' => User::class,
        'transaction' => Transaction::class,
        'note' => Note::class,
        'goal' => Goal::class,
        'loan' => Loan::class,
        'emi' => Emi::class,
        'account' => Account::class,
        'card' => Card::class,
        'subscription' => Subscription::class,
    ],

    // Authentication details that are not Application Settings.
    'auth' => [
        // Self-service email / mobile change confirmation links (D-01).
        'contact_change_hours' => 24,
        // Profile photos: private disk, images only.
        'photo_max_kb' => 2048,
    ],

    // Local testing through a tunnel (VS Code port forwarding): when set, every generated URL uses APP_URL.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Local-only component gallery (fictional data) for visual review of the Blade components.
    'component_gallery' => env('PMM_COMPONENT_GALLERY', false),

];
