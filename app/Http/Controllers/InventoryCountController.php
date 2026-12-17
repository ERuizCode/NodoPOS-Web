<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\SaveInventoryCountRequest;
use App\Http\Requests\Inventory\StartInventoryCountRequest;
use App\Models\Category;
use App\Models\InventoryCount;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryCountService;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InventoryCountController extends Controller
{
    public function __construct(private InventoryCountService $counts, private InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', InventoryCount::class);

        /** @var User $user */
        $user = $request->user();

        $stores = $user->accessibleStores()->where('active', true)->orderBy('name')->get(['id', 'code', 'name']);
        $storeId = $request->query('store_id');
        $storeId = is_string($storeId) && $stores->contains('id', $storeId) ? $storeId : null;

        $counts = InventoryCount::query()
            ->whereIn('store_id', $storeId !== null ? [$storeId] : $stores->pluck('id'))
            ->with(['store:id,code,name', 'category:id,name', 'user:id,name'])
            ->withCount('items')
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (InventoryCount $count) => [
                'id' => $count->id,
                'store' => $count->store->label,
                'category' => $count->category?->name,
                'status' => $count->status,
                'user' => $count->user->name,
                'items_count' => $count->items_count,
                'created_at' => $count->created_at?->toIso8601String(),
                'applied_at' => $count->applied_at?->toIso8601String(),
            ]);

        return Inertia::render('inventory/counts/Index', [
            'counts' => $counts,
            'filters' => ['store_id' => $storeId ?? ''],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'label' => $store->label])->all(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'canStart' => $user->can('create', InventoryCount::class),
        ]);
    }

    public function store(StartInventoryCountRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $categoryId = $request->validated('category_id');

        $count = $this->counts->start(
            $user,
            Store::query()->findOrFail((string) $request->validated('store_id')),
            $categoryId ? Category::query()->findOrFail((string) $categoryId) : null,
            $request->validated('notes'),
        );

        return to_route('inventory.counts.show', $count);
    }

    public function show(Request $request, InventoryCount $count): Response
    {
        Gate::authorize('view', $count);

        /** @var User $user */
        $user = $request->user();

        $count->load(['store:id,code,name', 'category:id,name', 'user:id,name', 'appliedBy:id,name']);
        $items = $count->items()->get()->keyBy('product_id');
        $search = trim((string) $request->query('search'));
        $open = $count->status === 'open';

        // An applied count lists what was counted; an open one lists every product that can be counted.
        $query = $open
            ? $this->inventory->stockQuery($count->store_id)
                ->when($count->category_id !== null, fn ($query) => $query->where('products.category_id', $count->category_id))
            : Product::query()->withTrashed()->whereIn('products.id', $items->keys());

        $products = $query
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("products.name like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("products.barcode like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("products.sku like ? escape '!'", [$this->like($search)])))
            ->orderBy('products.name')
            ->paginate(50)
            ->withQueryString()
            ->through(function (Product $product) use ($items, $open) {
                $item = $items->get($product->id);

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sku' => $product->sku,
                    'unit' => $product->unit,
                    'stock' => $open ? (int) $product->getAttribute('stock') : $item?->expected_quantity,
                    'counted' => $item?->counted_quantity,
                    'difference' => $item?->difference,
                ];
            });

        return Inertia::render('inventory/counts/Show', [
            'count' => [
                'id' => $count->id,
                'store' => $count->store->label,
                'category' => $count->category?->name,
                'status' => $count->status,
                'notes' => $count->notes,
                'user' => $count->user->name,
                'applied_by' => $count->appliedBy?->name,
                'created_at' => $count->created_at?->toIso8601String(),
                'applied_at' => $count->applied_at?->toIso8601String(),
                'items_count' => $items->count(),
            ],
            'products' => $products,
            'filters' => ['search' => $search],
            'canEdit' => $open && $user->can('update', $count),
        ]);
    }

    public function update(SaveInventoryCountRequest $request, InventoryCount $count): RedirectResponse
    {
        $this->counts->saveLines($count, $request->lines());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory_counts.saved')]);

        return back();
    }

    public function apply(Request $request, InventoryCount $count): RedirectResponse
    {
        Gate::authorize('update', $count);

        /** @var User $user */
        $user = $request->user();

        $this->counts->apply($user, $count);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory_counts.applied')]);

        return to_route('inventory.counts.show', $count);
    }

    public function cancel(InventoryCount $count): RedirectResponse
    {
        Gate::authorize('update', $count);

        $this->counts->cancel($count);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory_counts.cancelled')]);

        return to_route('inventory.counts.show', $count);
    }

    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
