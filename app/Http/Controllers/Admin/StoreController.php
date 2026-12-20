<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Admin\StoreRequest;
use App\Models\Setting;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StoreController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response|RedirectResponse
    {
        // The menu's Stores entry also opens its Registers and Devices tabs.
        if ($request->user()?->cannot('viewAny', Store::class)) {
            if ($request->user()->can('manage registers')) {
                return to_route('admin.registers.index');
            }

            if ($request->user()->can('pair devices')) {
                return to_route('admin.devices.index');
            }
        }

        Gate::authorize('viewAny', Store::class);

        $search = trim((string) $request->query('search'));

        $stores = Store::query()
            ->select(['id', 'code', 'name', 'phone', 'active'])
            ->withCount('registers')
            ->when($search !== '', fn ($query) => $this->whereSearch($query, $search, ['code', 'name']))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/stores/Index', [
            'stores' => $stores,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Store::class);

        return Inertia::render('admin/stores/Form', [
            'store' => null,
            'locales' => SetLocale::locales(),
            'defaultLocale' => Setting::values()['default_locale'],
            // The unique index includes soft-deleted stores, so their codes are taken too.
            'takenCodes' => Store::withTrashed()->pluck('code'),
        ]);
    }

    public function store(StoreRequest $request): RedirectResponse
    {
        Store::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('stores.created')]);

        return to_route('admin.stores.index');
    }

    public function edit(Store $store): Response
    {
        Gate::authorize('update', $store);

        return Inertia::render('admin/stores/Form', [
            'store' => $store->only(['id', 'code', 'name', 'address', 'phone', 'tax_id', 'legal_name', 'tax_regime', 'postal_code', 'locale', 'active']),
            'locales' => SetLocale::locales(),
            'codeLocked' => $store->sales()->exists(),
            'takenCodes' => [],
        ]);
    }

    public function update(StoreRequest $request, Store $store): RedirectResponse
    {
        $store->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('stores.updated')]);

        return to_route('admin.stores.index');
    }

    public function destroy(Store $store): RedirectResponse
    {
        Gate::authorize('delete', $store);

        if ($store->registers()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('stores.has_registers')]);

            return back();
        }

        $store->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('stores.deleted')]);

        return to_route('admin.stores.index');
    }
}
