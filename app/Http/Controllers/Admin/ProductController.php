<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ProductsExport;
use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Imports\ProductsImport;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Product::class);

        $search = trim((string) $request->query('search'));

        $products = Product::query()
            ->select(['id', 'category_id', 'parent_id', 'barcode', 'sku', 'name', 'price_cents', 'unit', 'active', 'image_path'])
            ->with(['category' => fn ($query) => $query->withTrashed()->select(['id', 'name']), 'parent' => fn ($query) => $query->withTrashed()->select(['id', 'name'])])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("barcode like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("sku like ? escape '!'", [$this->like($search)])))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'parent' => $product->parent?->name,
                'barcode' => $product->barcode,
                'sku' => $product->sku,
                'category' => $product->category?->name,
                'price_cents' => $product->price_cents,
                'unit' => $product->unit,
                'active' => $product->active,
                'image_url' => $product->image_path ? Storage::disk('public')->url($product->image_path) : null,
            ]);

        return Inertia::render('admin/products/Index', [
            'products' => $products,
            'filters' => ['search' => $search],
        ]);
    }

    public function export(): BinaryFileResponse
    {
        Gate::authorize('viewAny', Product::class);

        return Excel::download(new ProductsExport, 'products-'.now()->toDateString().'.xlsx');
    }

    public function import(Request $request, ProductsImport $import, ProductService $products): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,csv', 'max:2048']]);

        $result = $import->import($request->file('file'), $products);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('products.import_done', $result),
        ]);

        return to_route('admin.products.index');
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Product::class);

        // ?parent= starts a new variant with the parent's category, unit, price and tax.
        $parentId = $request->query('parent');
        $parent = is_string($parentId) ? Product::query()->whereNull('parent_id')->find($parentId) : null;

        return Inertia::render('admin/products/Form', [
            ...$this->formProps(null, $request->user()),
            'template' => $parent ? [
                'parent_id' => $parent->id,
                'category_id' => $parent->category_id,
                'unit' => $parent->unit,
                'price' => number_format($parent->price_cents / 100, 2, '.', ''),
                'tax_rate' => number_format($parent->tax_rate / 100, 2, '.', ''),
            ] : null,
        ]);
    }

    public function store(ProductRequest $request, ProductService $products): RedirectResponse
    {
        $storePrices = Gate::allows('editStorePrices', Product::class)
            ? $request->validated('store_prices')
            : null;

        $products->save(
            new Product,
            $request->productAttributes(),
            $storePrices,
            $this->uploadedImage($request),
            $request->boolean('remove_image'),
            $request->priceTiers(),
            $request->kitItems(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('products.created')]);

        return to_route('admin.products.index');
    }

    public function edit(Request $request, Product $product): Response
    {
        Gate::authorize('update', $product);

        return Inertia::render('admin/products/Form', $this->formProps($product, $request->user()));
    }

    public function update(ProductRequest $request, Product $product, ProductService $products): RedirectResponse
    {
        $storePrices = Gate::allows('editStorePrices', Product::class)
            ? $request->validated('store_prices')
            : null;

        $products->save(
            $product,
            $request->productAttributes(),
            $storePrices,
            $this->uploadedImage($request),
            $request->boolean('remove_image'),
            $request->priceTiers(),
            $request->kitItems(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('products.updated')]);

        return to_route('admin.products.index');
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

        if ($product->variants()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('products.delete_has_variants')]);

            return back();
        }

        if (Product::query()->whereHas('kitItems', fn ($query) => $query->where('component_id', $product->id))->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('products.delete_used_in_kit')]);

            return back();
        }

        $product->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('products.deleted')]);

        return to_route('admin.products.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(?Product $product, User $user): array
    {
        $canEditStorePrices = Gate::allows('editStorePrices', Product::class);

        $props = [
            'product' => $product ? [
                'id' => $product->id,
                'category_id' => $product->category_id,
                'parent_id' => $product->parent_id,
                'barcode' => $product->barcode,
                'sku' => $product->sku,
                'name' => $product->name,
                'description' => $product->description,
                'image_url' => $product->image_path ? Storage::disk('public')->url($product->image_path) : null,
                'unit' => $product->unit,
                'price' => number_format($product->price_cents / 100, 2, '.', ''),
                'price_tiers' => $product->priceTiers->map(fn ($tier) => [
                    'min_quantity' => (string) ($tier->min_quantity / 1000),
                    'price' => number_format($tier->price_cents / 100, 2, '.', ''),
                ])->all(),
                'kit_items' => $product->kitItems->map(fn ($item) => [
                    'component_id' => $item->component_id,
                    'quantity' => (string) ($item->quantity / 1000),
                ])->all(),
                'tax_rate' => number_format($product->tax_rate / 100, 2, '.', ''),
                'sat_product_code' => $product->sat_product_code,
                'sat_unit_code' => $product->sat_unit_code,
                'ieps_rate' => number_format($product->ieps_rate / 100, 2, '.', ''),
                'active' => $product->active,
            ] : null,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'units' => Product::UNITS,
            'canEditStorePrices' => $canEditStorePrices,
            'variants' => $product?->variants()->get(['id', 'name'])->all() ?? [],
            // Kit components: plain stock items only (no kits, no products with variants).
            // shortcut: every candidate goes in the select; switch to a search box for large catalogs.
            'components' => Product::query()
                ->doesntHave('kitItems')
                ->doesntHave('variants')
                ->when($product, fn ($query) => $query->whereKeyNot($product->id))
                ->orderBy('name')
                ->get(['id', 'name', 'unit'])
                ->all(),
        ];

        // A product with variants cannot become a variant itself (one level only).
        // shortcut: every top-level product goes in the select; switch to a search box for large catalogs.
        $props['parents'] = $props['variants'] === [] ? Product::query()
            ->whereNull('parent_id')
            ->when($product, fn ($query) => $query->whereKeyNot($product->id))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->all() : [];

        if ($canEditStorePrices) {
            $storePrices = $product?->storePrices()->get()->keyBy('store_id') ?? collect();

            // Only the user's stores: prices and minimums of other stores are not theirs to set.
            $props['stores'] = $user->accessibleStores()
                ->where('active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(function (Store $store) use ($storePrices) {
                    $current = $storePrices->get($store->id);

                    return [
                        'id' => $store->id,
                        'code' => $store->code,
                        'name' => $store->name,
                        'price' => $current?->price_cents !== null
                            ? number_format($current->price_cents / 100, 2, '.', '')
                            : null,
                        'min_stock' => number_format(($current->min_stock ?? 0) / 1000, 3, '.', ''),
                    ];
                })
                ->all();
        }

        return $props;
    }

    private function uploadedImage(ProductRequest $request): ?UploadedFile
    {
        $image = $request->file('image');

        return $image instanceof UploadedFile ? $image : null;
    }
}
