<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\User;
use App\Services\AppearanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    public function __construct(private AppearanceService $appearance) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $settings = Setting::values();
        // Read once per request; HandleInertiaRequests reuses it.
        $request->attributes->set('settings', $settings);
        $look = $this->appearance->forUser($user instanceof User ? $user : null, $settings);

        // Guests have no saved theme: their browser's cookie decides, as before.
        View::share('appearance', $user instanceof User ? $look['theme'] : ($request->cookie('appearance') ?? 'system'));
        View::share('appearanceAttrs', $look);
        View::share('brandVersion', $this->appearance->brandVersion($settings));
        View::share('brandName', $this->appearance->branding($settings)['name']);

        return $next($request);
    }
}
