<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RegisterRequest;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Register::class);

        $search = trim((string) $request->query('search'));

        $registers = Register::query()
            ->select(['id', 'store_id', 'code', 'name', 'active'])
            ->with(['store' => fn ($query) => $query->withTrashed()->select(['id', 'code', 'name'])])
            ->when($search !== '', fn ($query) => $this->whereSearch($query, $search, ['code', 'name']))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Register $register) => [
                'id' => $register->id,
                'store' => $register->store->label,
                'code' => $register->code,
                'name' => $register->name,
                'active' => $register->active,
            ]);

        return Inertia::render('admin/registers/Index', [
            'registers' => $registers,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Register::class);

        return Inertia::render('admin/registers/Form', [
            'register' => null,
            'stores' => Store::query()->orderBy('code')->get(['id', 'code', 'name']),
            // The unique index includes soft-deleted registers, so their codes are taken too.
            'takenCodes' => Register::withTrashed()->get(['store_id', 'code'])->groupBy('store_id')->map->pluck('code'),
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        Register::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('registers.created')]);

        return to_route('admin.registers.index');
    }

    public function edit(Register $register): Response
    {
        Gate::authorize('update', $register);

        return Inertia::render('admin/registers/Form', [
            'register' => $register->only(['id', 'store_id', 'code', 'name', 'active']),
            'stores' => Store::query()->orderBy('code')->get(['id', 'code', 'name']),
            'codeLocked' => Sale::query()->where('register_id', $register->id)->exists(),
            'takenCodes' => (object) [],
        ]);
    }

    public function update(RegisterRequest $request, Register $register): RedirectResponse
    {
        $register->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('registers.updated')]);

        return to_route('admin.registers.index');
    }

    public function destroy(Register $register): RedirectResponse
    {
        Gate::authorize('delete', $register);

        // Its open session still needs a closing count, so the register stays until then.
        if (RegisterOpening::query()->where('register_id', $register->id)->open()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('registers.has_open_session')]);

            return back();
        }

        $register->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('registers.deleted')]);

        return to_route('admin.registers.index');
    }
}
