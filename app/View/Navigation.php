<?php

namespace App\View;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Builds the sidebar for the current user and workspace from config/pmm-navigation.php. Only items whose
 * route exists and whose permission the user holds are returned; sections without items disappear.
 */
final class Navigation
{
    /** @return array{sections: list<array{label: string, items: list<array<string, mixed>>}>, home: ?string, switcher: ?array{personal: string, admin: string}, search: ?string, help: ?string} */
    public static function for(?User $user, string $workspace = 'personal'): array
    {
        $workspace = $workspace === 'admin' ? 'admin' : 'personal';
        $sections = [];

        if ($user !== null) {
            foreach (config("pmm-navigation.{$workspace}", []) as $section) {
                $items = [];
                foreach ($section['items'] as $item) {
                    if (! Route::has($item['route']) || ($item['permission'] !== null && ! Gate::forUser($user)->allows($item['permission']))) {
                        continue;
                    }
                    $items[] = [
                        'label' => $item['label'],
                        'icon' => $item['icon'],
                        'href' => route($item['route']),
                        'active' => request()->routeIs($item['route'], preg_replace('/\.(index|edit)$/', '', $item['route']).'.*'),
                        'badge' => null,
                    ];
                }
                if ($items !== []) {
                    $sections[] = ['label' => $section['label'], 'items' => $items];
                }
            }
        }

        $personalHome = self::routeOrNull('workspace.dashboard');
        $adminHome = self::routeOrNull('admin.dashboard');
        $switcher = $user !== null && $user->user_type?->hasAdministrationWorkspace() && $personalHome && $adminHome
            ? ['personal' => $personalHome, 'admin' => $adminHome]
            : null;

        return [
            'sections' => $sections,
            'home' => $workspace === 'admin' ? ($adminHome ?? url('/')) : ($personalHome ?? url('/')),
            'switcher' => $switcher,
            'search' => $workspace === 'personal' && $user !== null && Gate::forUser($user)->allows('search.view') ? self::routeOrNull('workspace.search') : null,
            'help' => self::routeOrNull('help.index'),
        ];
    }

    private static function routeOrNull(string $name): ?string
    {
        return Route::has($name) ? route($name) : null;
    }
}
