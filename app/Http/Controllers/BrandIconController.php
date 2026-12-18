<?php

namespace App\Http\Controllers;

use App\Services\AppearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** The browser-tab icon, following the business logo choice; public because the login page uses it too. */
class BrandIconController extends Controller
{
    public function __invoke(AppearanceService $appearance): RedirectResponse|Response
    {
        $brand = $appearance->branding();

        if ($brand['logo_type'] === 'image' && $brand['logo_url'] !== null) {
            return redirect($brand['logo_url']);
        }

        if (in_array($brand['logo_type'], ['initials', 'icon'], true)) {
            return response()
                ->view('brand-icon', ['type' => $brand['logo_type'], 'initials' => $brand['initials']])
                ->header('Content-Type', 'image/svg+xml')
                ->header('Cache-Control', 'public, max-age=86400');
        }

        return redirect('/favicon.svg');
    }
}
