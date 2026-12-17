<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdministrationWorkspace;
use App\Http\Middleware\EnsurePermission;
use App\Listeners\RecordLogout;
use App\Listeners\RecordNotificationDispatch;
use App\Logging\RedactSensitiveContext;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\BankInstitution;
use App\Models\Budget;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Emi;
use App\Models\Goal;
use App\Models\Loan;
use App\Models\Note;
use App\Models\NoteCategory;
use App\Models\Reconciliation;
use App\Models\RecurringRule;
use App\Models\Reminder;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WhatIfScenario;
use App\Policies\AccountPolicy;
use App\Policies\AttachmentPolicy;
use App\Policies\BankInstitutionPolicy;
use App\Policies\BudgetPolicy;
use App\Policies\CardPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ContactPolicy;
use App\Policies\EmiPolicy;
use App\Policies\GoalPolicy;
use App\Policies\LoanPolicy;
use App\Policies\NoteCategoryPolicy;
use App\Policies\NotePolicy;
use App\Policies\ReconciliationPolicy;
use App\Policies\RecurringRulePolicy;
use App\Policies\ReminderPolicy;
use App\Policies\SubscriptionPolicy;
use App\Policies\TagPolicy;
use App\Policies\TransactionPolicy;
use App\Policies\UserAccountPolicy;
use App\Policies\WhatIfScenarioPolicy;
use App\Services\Authorization\PermissionService;
use App\Services\References\ReferenceAllocator;
use App\Support\AppSettings;
use App\Support\DisposableDatabase;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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

        // Behind a tunnel the forwarded request still says localhost:8000; build every URL and redirect from
        // APP_URL (the tunnel address) instead. Only when TRUSTED_PROXIES is set (local testing).
        if (filled(config('pmm.trusted_proxies')) && filled(config('app.url'))) {
            URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Session timeout and "Keep me signed in" duration come from Application Settings (session.lifetime_minutes,
        // session.remember_days), so the Super Admin can change them without editing .env. Applied before the
        // session and guard start; SESSION_LIFETIME and Laravel's default are only fallbacks.
        if (! $this->app->runningInConsole()) {
            try {
                config([
                    'session.lifetime' => max(5, AppSettings::int('session.lifetime_minutes')),
                    // "Keep me signed in" cookie lifetime (SessionGuard reads it in minutes).
                    'auth.guards.web.remember' => max(1, AppSettings::int('session.remember_days')) * 1440,
                ]);
            } catch (\Throwable) {
                // Database not reachable yet (e.g. before the first migration): keep SESSION_LIFETIME.
            }
        }

        // Administrative abilities on accounts (who may act on whom). Never financial access.
        Gate::policy(User::class, UserAccountPolicy::class);

        // Financial records: the module permission AND ownership, for every user type alike.
        Gate::policy(Account::class, AccountPolicy::class);
        Gate::policy(BankInstitution::class, BankInstitutionPolicy::class);
        Gate::policy(Card::class, CardPolicy::class);
        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);
        Gate::policy(Reconciliation::class, ReconciliationPolicy::class);
        Gate::policy(Budget::class, BudgetPolicy::class);
        Gate::policy(Goal::class, GoalPolicy::class);
        Gate::policy(WhatIfScenario::class, WhatIfScenarioPolicy::class);
        Gate::policy(Loan::class, LoanPolicy::class);
        Gate::policy(Emi::class, EmiPolicy::class);
        Gate::policy(Subscription::class, SubscriptionPolicy::class);
        Gate::policy(RecurringRule::class, RecurringRulePolicy::class);
        Gate::policy(Note::class, NotePolicy::class);
        Gate::policy(NoteCategory::class, NoteCategoryPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(Reminder::class, ReminderPolicy::class);

        // New passwords: at least password.min_length characters (10), letters and numbers.
        Password::defaults(fn () => Password::min(max(8, AppSettings::int('password.min_length')))->letters()->numbers());

        Event::listen(Logout::class, RecordLogout::class);
        Event::listen([NotificationSent::class, NotificationFailed::class], RecordNotificationDispatch::class);

        // Code entry and resend, password-confirmed security actions and other sensitive forms.
        RateLimiter::for('pmm-otp', fn (Request $request) => Limit::perMinute(10)->by($request->session()->getId().'|'.$request->ip()));
        RateLimiter::for('pmm-sensitive', fn (Request $request) => Limit::perMinute(10)->by(($request->user()?->getKey() ?? 'guest').'|'.$request->ip()));

        // migrate:fresh / refresh / reset and db:wipe (and RefreshDatabase) only on a marked disposable database.
        if ($this->app->runningInConsole()) {
            DB::prohibitDestructiveCommands(! DisposableDatabase::isMarked(DB::connection()));
        }
    }
}
