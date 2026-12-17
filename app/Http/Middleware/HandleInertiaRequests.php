<?php

namespace App\Http\Middleware;

use App\Models\Permission;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'can' => $user instanceof User
                    ? ($user->hasRole(User::ADMIN_ROLE) ? Permission::pluck('name')->all() : $user->getAllPermissions()->pluck('name')->all())
                    : [],
            ],
            // shortcut: runs one aggregate query on every Inertia request, cache it if it gets slow.
            'lowStock' => fn () => $user instanceof User && $user->can('view inventory')
                ? app(InventoryService::class)->lowStockCount($user->accessibleStores()->where('active', true)->pluck('id')->all())
                : null,
            'locale' => app()->getLocale(),
            'locales' => SetLocale::locales(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
