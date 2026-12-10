<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdministrationWorkspace;
use App\Http\Middleware\EnsurePermission;
use App\Logging\RedactSensitiveContext;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use App\Services\References\ReferenceAllocator;
use App\Support\DisposableDatabase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PermissionService::class);
        $this->app->singleton(ReferenceAllocator::class);

        // The approved MariaDB settings: InnoDB, utf8mb4_unicode_ci, strict mode, UTC session time zone.
        // Applied before any connection is opened, so they hold for every environment.
        foreach (['mariadb', 'mysql'] as $connection) {
            if (config()->has("database.connections.{$connection}")) {
                config([
                    "database.connections.{$connection}.engine" => config('pmm.database.engine'),
                    "database.connections.{$connection}.charset" => config('pmm.database.charset'),
                    "database.connections.{$connection}.collation" => config('pmm.database.collation'),
                    "database.connections.{$connection}.strict" => true,
                    "database.connections.{$connection}.timezone" => config('pmm.database.timezone'),
                ]);
            }
        }

        // Every log channel removes secrets and private financial details from log context.
        foreach (array_keys(config('logging.channels', [])) as $channel) {
            $taps = config("logging.channels.{$channel}.tap", []);
            config(["logging.channels.{$channel}.tap" => array_values(array_unique([...$taps, RedactSensitiveContext::class]))]);
        }
    }

    public function boot(Router $router): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Relation::enforceMorphMap(config('pmm.morph_map'));

        $router->aliasMiddleware('permission', EnsurePermission::class);
        $router->aliasMiddleware('workspace.admin', EnsureAdministrationWorkspace::class);

        // Catalogue keys (e.g. 'transactions.view') are answered by the PermissionService. There is no
        // blanket "Super Admin can do everything": record-level abilities still go to the Policies, which
        // always check ownership.
        Gate::before(function (User $user, string $ability): ?bool {
            $permissions = $this->app->make(PermissionService::class);

            return $permissions->isCatalogueKey($ability) ? $permissions->allows($user, $ability) : null;
        });

        // migrate:fresh / refresh / reset and db:wipe (and RefreshDatabase) only on a marked disposable database.
        if ($this->app->runningInConsole()) {
            DB::prohibitDestructiveCommands(! DisposableDatabase::isMarked(DB::connection()));
        }
    }
}
