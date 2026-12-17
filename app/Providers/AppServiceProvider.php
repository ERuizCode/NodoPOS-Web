<?php

namespace App\Providers;

use App\Models\Device;
use App\Models\InventoryCount;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockTransfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole(User::ADMIN_ROLE) ? true : null);

        // Fixed keys in *_type (not class names): they travel to the desktop and must not break when classes move.
        Relation::enforceMorphMap([
            'user' => User::class,
            'device' => Device::class,
            'sale' => Sale::class,
            'sale_return' => SaleReturn::class,
            'purchase' => Purchase::class,
            'inventory_count' => InventoryCount::class,
            'stock_transfer' => StockTransfer::class,
        ]);

        // Behind Nginx/Cloudflare the per-IP rate limits need the real client IP.
        TrustProxies::at(config('app.trusted_proxies'));

        RateLimiter::for('pairing', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perHour(10)->by($request->ip()),
        ]);
        RateLimiter::for('sync-ip', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('sync', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getKey() ?? $request->ip()));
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
