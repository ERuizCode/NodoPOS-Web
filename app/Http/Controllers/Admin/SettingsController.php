<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\Setting;
use App\Services\ProductImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('update', Setting::class);

        return Inertia::render('settings/Business', [
            'settings' => ['default_tax_rate' => Setting::defaultTaxPercent()] + Setting::values(),
            'locales' => SetLocale::locales(),
        ]);
    }

    public function update(SettingsRequest $request, ProductImageService $images): RedirectResponse
    {
        $data = $request->settings();
        $current = Setting::values()['logo_path'];
        $path = $data['logo_type'] === 'image' ? $current : null;

        if ($data['logo_type'] === 'image' && $request->hasFile('logo')) {
            $path = $images->store($request->file('logo'), 'branding', 'logo');
        }

        Setting::store($data + ['logo_path' => $path]);

        if ($current !== null && $current !== $path) {
            $images->delete($current);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('business.saved')]);

        return to_route('business.edit');
    }
}
