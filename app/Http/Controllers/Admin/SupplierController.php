<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Supplier::class);

        $search = trim((string) $request->query('search'));

        $suppliers = Supplier::query()
            ->select(['id', 'name', 'contact_name', 'email', 'phone'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("tax_id like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("email like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("phone like ? escape '!'", [$this->like($search)])))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Supplier::class);

        return Inertia::render('admin/suppliers/Form', ['supplier' => null]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('suppliers.created')]);

        return to_route('admin.suppliers.index');
    }

    public function edit(Supplier $supplier): Response
    {
        Gate::authorize('update', $supplier);

        return Inertia::render('admin/suppliers/Form', [
            'supplier' => $supplier->only(['id', 'name', 'tax_id', 'contact_name', 'email', 'phone', 'address']),
        ]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('suppliers.updated')]);

        return to_route('admin.suppliers.index');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        Gate::authorize('delete', $supplier);

        $supplier->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('suppliers.deleted')]);

        return to_route('admin.suppliers.index');
    }
}
