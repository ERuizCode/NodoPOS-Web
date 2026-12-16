<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /** @var list<string>|null */
    private static ?array $idiomas = null;

    /**
     * Idiomas soportados: una subcarpeta en lang/ con su lang/<x>.json.
     *
     * @return list<string>
     */
    public static function idiomas(): array
    {
        return self::$idiomas ??= collect(glob(lang_path('*'), GLOB_ONLYDIR) ?: [])
            ->map('basename')
            ->filter(fn ($idioma) => is_file(lang_path("$idioma.json")))
            ->values()
            ->all();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $soportados = self::idiomas();

        // getPreferredLanguage() devuelve el primer soportado si nada coincide, por eso se recorre a mano.
        $navegador = collect($request->getLanguages())
            ->map(fn ($idioma) => strtolower(substr($idioma, 0, 2)));

        $elegido = collect([$request->user()?->idioma, $request->session()->get('idioma')])
            ->merge($navegador)
            ->first(fn ($idioma) => in_array($idioma, $soportados, true))
            ?? config('app.fallback_locale');

        App::setLocale($elegido);

        return $next($request);
    }
}
