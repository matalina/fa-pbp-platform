<?php

namespace App\Providers;

use App\Chat\ChatAccess;
use App\Enums\Permission;
use App\Forums\ForumAccess;
use App\Models\User;
use App\Notifications\StaffNotifications;
use App\Online\OnlineTracker;
use App\Support\SiteSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SiteSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePermissions();
        // Approval-queue and report notifications follow the items themselves.
        StaffNotifications::register();
        // Who's online: signing in or out shows straight away.
        OnlineTracker::register();
    }

    /**
     * Each permission is a gate; admins pass every gate.
     */
    protected function configurePermissions(): void
    {
        Gate::before(fn (User $user) => $user->is_admin ? true : null);

        // Admin-only tools (site settings). Gate::before lets admins through.
        Gate::define('admin', fn (User $user) => false);

        // The shared staff queue: new accounts and characters.
        Gate::define('review-queue', fn (User $user) => $user->hasPermission(Permission::ApproveAccounts)
            || $user->hasPermission(Permission::ApproveCharacters));

        // Moderates at least one forum: Staff, moderate-forums, or a forum's moderator group.
        // Staff tools that aren't tied to one permission (the bot list).
        Gate::define('staff', fn (User $user) => $user->isStaff());

        Gate::define('moderate-any', fn (User $user) => app(ForumAccess::class)->moderatesAny($user)
            || app(ChatAccess::class)->moderatesAny($user));

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
