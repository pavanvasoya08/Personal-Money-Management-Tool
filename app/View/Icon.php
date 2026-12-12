<?php

namespace App\View;

/**
 * Icons are Lucide (lucide-static icon font, bundled locally): <i class="icon-wallet" aria-hidden="true"></i>.
 * Browse names at lucide.dev/icons and prefix them with "icon-". Bootstrap Icons were replaced on
 * 12 Dec 2026; a value saved earlier (for example a category icon "bi-cart") is shown with its Lucide
 * equivalent, and anything unknown falls back to the given default.
 */
final class Icon
{
    /** Bootstrap Icons name => Lucide class, for values stored before the switch. */
    public const LEGACY = [
        'bi-activity' => 'icon-activity',
        'bi-alarm' => 'icon-alarm-clock',
        'bi-archive' => 'icon-archive',
        'bi-arrow-counterclockwise' => 'icon-rotate-ccw',
        'bi-arrow-down-left' => 'icon-arrow-down-left',
        'bi-arrow-down-up' => 'icon-arrow-up-down',
        'bi-arrow-left' => 'icon-arrow-left',
        'bi-arrow-left-right' => 'icon-arrow-left-right',
        'bi-arrow-repeat' => 'icon-repeat',
        'bi-arrow-right' => 'icon-arrow-right',
        'bi-arrow-up-right' => 'icon-arrow-up-right',
        'bi-bank' => 'icon-landmark',
        'bi-bar-chart-line' => 'icon-chart-column',
        'bi-bell' => 'icon-bell',
        'bi-book' => 'icon-book-open',
        'bi-box-arrow-in-down-left' => 'icon-log-in',
        'bi-box-arrow-in-right' => 'icon-log-in',
        'bi-box-arrow-right' => 'icon-log-out',
        'bi-box-arrow-up' => 'icon-upload',
        'bi-box-arrow-up-right' => 'icon-external-link',
        'bi-broadcast' => 'icon-radio',
        'bi-calculator' => 'icon-calculator',
        'bi-calendar2-range' => 'icon-calendar-range',
        'bi-calendar3' => 'icon-calendar',
        'bi-camera' => 'icon-camera',
        'bi-cart' => 'icon-shopping-cart',
        'bi-cash-coin' => 'icon-banknote',
        'bi-cash-stack' => 'icon-hand-coins',
        'bi-check' => 'icon-check',
        'bi-check-circle' => 'icon-circle-check',
        'bi-check-circle-fill' => 'icon-circle-check',
        'bi-check2' => 'icon-check',
        'bi-check2-circle' => 'icon-circle-check',
        'bi-check2-square' => 'icon-square-check',
        'bi-chevron-expand' => 'icon-chevrons-up-down',
        'bi-chevron-left' => 'icon-chevron-left',
        'bi-chevron-right' => 'icon-chevron-right',
        'bi-circle' => 'icon-circle',
        'bi-clock' => 'icon-clock',
        'bi-collection-play' => 'icon-tv',
        'bi-credit-card' => 'icon-credit-card',
        'bi-cup-hot' => 'icon-coffee',
        'bi-dot' => 'icon-dot',
        'bi-download' => 'icon-download',
        'bi-envelope' => 'icon-mail',
        'bi-envelope-check' => 'icon-mail-check',
        'bi-exclamation-circle' => 'icon-circle-alert',
        'bi-exclamation-octagon' => 'icon-octagon-alert',
        'bi-exclamation-triangle' => 'icon-triangle-alert',
        'bi-exclamation-triangle-fill' => 'icon-triangle-alert',
        'bi-eye' => 'icon-eye',
        'bi-eye-slash' => 'icon-eye-off',
        'bi-file-earmark-bar-graph' => 'icon-file-chart-column',
        'bi-files' => 'icon-files',
        'bi-flag' => 'icon-flag',
        'bi-funnel' => 'icon-funnel',
        'bi-gear' => 'icon-settings',
        'bi-graph-up-arrow' => 'icon-trending-up',
        'bi-grid-1x2' => 'icon-layout-dashboard',
        'bi-hourglass-bottom' => 'icon-hourglass',
        'bi-hourglass-split' => 'icon-hourglass',
        'bi-house' => 'icon-house',
        'bi-inbox' => 'icon-inbox',
        'bi-info-circle' => 'icon-info',
        'bi-info-circle-fill' => 'icon-info',
        'bi-journal-check' => 'icon-clipboard-check',
        'bi-journal-text' => 'icon-notebook-text',
        'bi-key' => 'icon-key-round',
        'bi-laptop' => 'icon-laptop',
        'bi-layout-split' => 'icon-columns-2',
        'bi-list' => 'icon-menu',
        'bi-list-ul' => 'icon-list',
        'bi-lock' => 'icon-lock',
        'bi-paperclip' => 'icon-paperclip',
        'bi-pause-circle' => 'icon-circle-pause',
        'bi-pencil' => 'icon-pencil',
        'bi-people' => 'icon-users',
        'bi-people-fill' => 'icon-users',
        'bi-person' => 'icon-user',
        'bi-person-badge' => 'icon-id-card',
        'bi-person-gear' => 'icon-user-cog',
        'bi-person-lines-fill' => 'icon-contact',
        'bi-person-plus' => 'icon-user-plus',
        'bi-phone' => 'icon-smartphone',
        'bi-pie-chart' => 'icon-chart-pie',
        'bi-piggy-bank' => 'icon-piggy-bank',
        'bi-play-circle' => 'icon-circle-play',
        'bi-plus-lg' => 'icon-plus',
        'bi-question-circle' => 'icon-circle-help',
        'bi-search' => 'icon-search',
        'bi-shield-check' => 'icon-shield-check',
        'bi-shield-lock' => 'icon-shield',
        'bi-shield-x' => 'icon-shield-x',
        'bi-sign-stop' => 'icon-ban',
        'bi-signpost-split' => 'icon-signpost',
        'bi-sliders' => 'icon-sliders-horizontal',
        'bi-sliders2' => 'icon-sliders-vertical',
        'bi-snow2' => 'icon-snowflake',
        'bi-sort-down' => 'icon-arrow-down-wide-narrow',
        'bi-sort-up' => 'icon-arrow-up-narrow-wide',
        'bi-speedometer' => 'icon-gauge',
        'bi-speedometer2' => 'icon-gauge',
        'bi-tag' => 'icon-tag',
        'bi-tags' => 'icon-tags',
        'bi-three-dots' => 'icon-ellipsis',
        'bi-tools' => 'icon-wrench',
        'bi-trash3' => 'icon-trash-2',
        'bi-trophy' => 'icon-trophy',
        'bi-unlock' => 'icon-lock-open',
        'bi-wallet2' => 'icon-wallet',
        'bi-x' => 'icon-x',
        'bi-x-circle' => 'icon-circle-x',
        'bi-x-octagon' => 'icon-octagon-x',
        'bi-x-octagon-fill' => 'icon-octagon-x',
    ];

    public static function cls(?string $icon, string $default = 'icon-tag'): string
    {
        if ($icon === null || $icon === '') {
            return $default;
        }
        if (str_starts_with($icon, 'icon-')) {
            return $icon;
        }

        return self::LEGACY[$icon] ?? $default;
    }
}
