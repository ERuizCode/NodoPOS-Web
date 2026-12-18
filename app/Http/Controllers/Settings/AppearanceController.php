<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AppearanceRequest;
use App\Models\Setting;
use App\Services\AppearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AppearanceController extends Controller
{
    public function __construct(private AppearanceService $appearance) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Appearance', [
            'canSetDefault' => $request->user()->can('update', Setting::class),
            'businessDefault' => $this->appearance->businessDefault(),
        ]);
    }

    public function update(AppearanceRequest $request): RedirectResponse
    {
        $this->appearance->update($request->user(), $request->appearance());

        // The new preference must win over the sidebar state the browser remembered.
        if ($request->has('sidebar')) {
            Cookie::queue(Cookie::forget('sidebar_state'));
        }

        return back();
    }

    public function editAccessibility(Request $request): Response
    {
        return Inertia::render('settings/Accessibility', [
            'canSetDefault' => $request->user()->can('update', Setting::class),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->appearance->reset($request->user(), 'appearance');
        Cookie::queue(Cookie::forget('sidebar_state'));

        return back();
    }

    public function destroyAccessibility(Request $request): RedirectResponse
    {
        $this->appearance->reset($request->user(), 'accessibility');

        return back();
    }

    public function storeDefault(Request $request): RedirectResponse
    {
        Gate::authorize('update', Setting::class);

        $this->appearance->saveAsDefault($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('appearance.default_saved')]);

        return back();
    }
}
