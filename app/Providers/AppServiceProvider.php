<?php

namespace App\Providers;

use App\Models\Compra;
use App\Models\Dispositivo;
use App\Models\User;
use App\Models\Venta;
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

        // Única excepción a "no revisar por nombre de rol" (ver especificación): admin lo puede todo.
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole('admin') ? true : null);

        // Claves fijas en *_type (no nombres de clase): viajan al escritorio y no deben romperse al mover clases.
        Relation::enforceMorphMap([
            'user' => User::class,
            'dispositivo' => Dispositivo::class,
            'venta' => Venta::class,
            'compra' => Compra::class,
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
