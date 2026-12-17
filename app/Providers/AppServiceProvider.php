<?php

namespace App\Providers;

use App\Models\Account;
use App\Models\User;
use App\Modules\IdentityAccess\Models\AuditLog;
use App\Modules\IdentityAccess\Observers\AuditModelObserver;
use App\Modules\IntegrationEngine\Models\Ingestion;
use App\Modules\IntegrationEngine\Models\OutboundOrderExport;
use App\Policies\AuditLogPolicy;
use App\Policies\IngestionPolicy;
use App\Policies\OutboundOrderExportPolicy;
use App\Portal\Assistant\Contracts\AiProvider;
use App\Portal\Assistant\LaravelAiProvider;
use Carbon\CarbonImmutable;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Database\Eloquent\Model;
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
        $this->app->bind(AiProvider::class, LaravelAiProvider::class);

        FilamentAsset::register([
            Css::make('custom-stylesheet', __DIR__.'/../../resources/css/custom.css'),
        ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Ingestion::class, IngestionPolicy::class);
        Gate::policy(OutboundOrderExport::class, OutboundOrderExportPolicy::class);
        Gate::before(fn (User $user): ?bool => $user->hasRole('super-admin') ? true : null);

        Account::observe(AuditModelObserver::class);
        User::observe(AuditModelObserver::class);

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::preventLazyLoading(
            fn ($query) => $this->app->environment('local')
                ? logger()->warning('Lazy loading detected: '.$query->toSql())
                : null
        );

        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) {
            $class = $model::class;

            info("Attempted to lazy load [{$relation}] on model [{$class}].");
        });

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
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
