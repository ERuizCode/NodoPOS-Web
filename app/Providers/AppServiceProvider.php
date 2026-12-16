<?php

namespace App\Providers;

use App\Models\Device;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Only exception to "never check by role name" (see the specification): admin can do everything.
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole('admin') ? true : null);

        // Fixed keys in *_type (not class names): they travel to the desktop and must not break when classes move.
        Relation::enforceMorphMap([
            'user' => User::class,
            'device' => Device::class,
            'sale' => Sale::class,
            'purchase' => Purchase::class,
        ]);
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
