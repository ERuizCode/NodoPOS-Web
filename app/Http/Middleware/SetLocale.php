<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /** @var list<string>|null */
    private static ?array $locales = null;

    /**
     * Supported locales: a subfolder in lang/ with its lang/<x>.json.
     *
     * @return list<string>
     */
    public static function locales(): array
    {
        return self::$locales ??= collect(glob(lang_path('*'), GLOB_ONLYDIR) ?: [])
            ->map('basename')
            ->filter(fn ($locale) => is_file(lang_path("$locale.json")))
            ->values()
            ->all();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $supported = self::locales();

        // getPreferredLanguage() returns the first supported one if nothing matches, so we walk the list by hand.
        $browser = collect($request->getLanguages())
            ->map(fn ($locale) => strtolower(substr($locale, 0, 2)));

        $chosen = collect([$request->user()?->locale, $request->session()->get('locale')])
            ->merge($browser)
            ->first(fn ($locale) => in_array($locale, $supported, true))
            ?? config('app.fallback_locale');

        App::setLocale($chosen);

        return $next($request);
    }
}
