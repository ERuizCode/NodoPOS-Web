<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Category::class);

        $search = trim((string) $request->query('search'));

        $categories = Category::query()
            ->select(['id', 'name', 'description'])
            ->withCount('products')
            ->when($search !== '', fn ($query) => $query->whereRaw("name like ? escape '!'", [$this->like($search)]))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/categories/Index', [
            'categories' => $categories,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Category::class);

        return Inertia::render('admin/categories/Form', ['category' => null]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $category = Category::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('categories.created')]);

        if (! $request->boolean('inline')) {
            return to_route('admin.categories.index');
        }

        // Created from a category picker: go back there with the new one so it can be selected.
        Inertia::flash('created_category', $category->only(['id', 'name']));

        return back();
    }

    public function edit(Category $category): Response
    {
        Gate::authorize('update', $category);

        return Inertia::render('admin/categories/Form', [
            'category' => $category->only(['id', 'name', 'description']),
        ]);
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('categories.updated')]);

        return to_route('admin.categories.index');
    }

    public function destroy(Category $category): RedirectResponse
    {
        Gate::authorize('delete', $category);

        if ($category->products()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('categories.has_products')]);

            return back();
        }

        $category->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('categories.deleted')]);

        return to_route('admin.categories.index');
    }
}
