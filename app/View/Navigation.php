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
    /** @return array{sections: list<array{label: string, items: list<array<string, mixed>>}>, home: ?string, switcher: ?array{personal: string, admin: string}, search: ?string} */
    public static function for(?User $user, string $workspace = 'personal'): array
    {
        $workspace = $workspace === 'admin' ? 'admin' : 'personal';
        $sections = [];

        if ($user !== null) {
            foreach (config("pmm-navigation.{$workspace}", []) as $section) {
                $items = [];
                foreach ($section['items'] as $item) {
                    // A hub (SIM-001): one sidebar entry for several pages; it opens the first page the user may see
                    // and stays active on all of them. Each page still checks its own permission.
                    if (isset($item['hub'])) {
                        $pages = array_values(array_filter($item['hub'], fn ($page) => Route::has($page[0]) && ($page[1] === null || Gate::forUser($user)->allows($page[1]))));
                        if ($pages === []) {
                            continue;
                        }
                        $items[] = [
                            'label' => $item['label'], 'icon' => $item['icon'] ?? null, 'href' => route($pages[0][0]),
                            'active' => collect($pages)->contains(fn ($page) => request()->routeIs($page[0], preg_replace('/\.(index|edit)$/', '', $page[0]).'.*')),
                            'badge' => null,
                        ];

                        continue;
                    }
                    if (! Route::has($item['route']) || ($item['permission'] !== null && ! Gate::forUser($user)->allows($item['permission']))) {
                        continue;
                    }
                    $items[] = [
                        'label' => $item['label'],
                        'icon' => $item['icon'] ?? null,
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
        // An Admin whose role has no own-workspace modules (administration work only, 17 Dec 2026) gets no switcher.
        $switcher = $user !== null && $user->user_type?->hasAdministrationWorkspace() && $personalHome && $adminHome
            && Gate::forUser($user)->allows('dashboard.view')
            ? ['personal' => $personalHome, 'admin' => $adminHome]
            : null;

        return [
            'sections' => $sections,
            // Without the personal dashboard (an administration-only Admin) the brand link goes to Administration.
            'home' => $workspace === 'admin' || ($user !== null && $adminHome && $user->user_type?->hasAdministrationWorkspace() && ! Gate::forUser($user)->allows('dashboard.view'))
                ? ($adminHome ?? url('/'))
                : ($personalHome ?? url('/')),
            'switcher' => $switcher,
            'search' => $workspace === 'personal' && $user !== null && Gate::forUser($user)->allows('search.view') ? self::routeOrNull('workspace.search') : null,
        ];
    }

    /**
     * The pages of a hub the user may open, for its tab strip: list of [label, route name, active].
     *
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    public static function hub(?User $user, string $label): array
    {
        foreach (config('pmm-navigation.personal', []) as $section) {
            foreach ($section['items'] as $item) {
                if (($item['label'] ?? null) === $label && isset($item['hub']) && $user !== null) {
                    return array_values(array_map(
                        fn ($page) => [$page[2], $page[0], request()->routeIs($page[0], preg_replace('/\.(index|edit)$/', '', $page[0]).'.*')],
                        array_filter($item['hub'], fn ($page) => Route::has($page[0]) && ($page[1] === null || Gate::forUser($user)->allows($page[1]))),
                    ));
                }
            }
        }

        return [];
    }

    private static function routeOrNull(string $name): ?string
    {
        return Route::has($name) ? route($name) : null;
    }
}
