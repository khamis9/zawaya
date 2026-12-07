<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Enums\WeeklyPlanSection;
use App\Models\User;
use App\Support\CatalogLists;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The managed category and size lists, read once per request.
        $this->app->scoped(CatalogLists::class);

        // `php artisan serve` hands PHP only a short list of environment
        // variables. On Windows, Chromium (PDF rendering) then has no temp or
        // profile folder and fails while streaming the PDF ("IO.read: Read
        // failed"). Development only: production runs PHP-FPM.
        ServeCommand::$passthroughVariables = [
            ...ServeCommand::$passthroughVariables,
            'TEMP',
            'TMP',
            'USERPROFILE',
            'LOCALAPPDATA',
            'APPDATA',
            'PUPPETEER_CACHE_DIR',
        ];
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRouteParameters();
    }

    /**
     * Record ids in URLs are digits: "/preforms/abc" or an id too large for
     * bigint is a 404, not a database error (a 500, logged as an error).
     */
    protected function configureRouteParameters(): void
    {
        Route::patterns(array_fill_keys(
            ['area', 'category', 'closing', 'customer', 'employee', 'entry', 'record', 'item', 'line', 'maintenance', 'model', 'order', 'payment', 'preform', 'role', 'size', 'supplier', 'supplier_item', 'user'],
            '[0-9]{1,18}',
        ));
    }

    /**
     * Grant administrators every ability, including permissions added before the next re-seed.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(fn (User $user): ?bool => $user->hasRole(RoleName::Admin) ? true : null);

        // The weekly plan opens for anyone with at least one of its sections.
        Gate::define('view-weekly-plan', fn (User $user): bool => WeeklyPlanSection::visibleTo($user) !== []);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Inertia props receive resources as plain objects (paginated collections keep data/links/meta).
        JsonResource::withoutWrapping();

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
